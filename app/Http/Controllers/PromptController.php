<?php

namespace App\Http\Controllers;

use App\Models\Favourite;
use App\Models\Prompt;
use App\Models\PromptCategory;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Response;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

class PromptController extends Controller
{
    /**
     * Permanently remove prompt_library rows (and their favourites) that use any of the given category ids.
     *
     * @param  array<int|string>  $categoryIds
     */
    protected function deletePromptsLinkedToCategories(array $categoryIds): void
    {
        $categoryIds = array_values(array_filter(array_map('intval', $categoryIds)));
        if ($categoryIds === [] || ! Schema::hasColumn('prompt_library', 'category_id')) {
            return;
        }

        $promptIds = Prompt::query()
            ->whereIn('category_id', $categoryIds)
            ->pluck('id');

        if ($promptIds->isNotEmpty()) {
            Favourite::query()
                ->where('type', 'prompt')
                ->whereIn('item_id', $promptIds)
                ->delete();
        }

        Prompt::query()
            ->whereIn('category_id', $categoryIds)
            ->delete();
    }

    protected function promptQueryForCurrentUser(?Request $request = null)
    {
        $query = Prompt::query()
            ->where(function ($query) {
                $query->where('user_id', auth()->id())
                    ->orWhere('show_for_all', true);
            });

        if (Schema::hasTable('prompt_categories')) {
            $query->with('category.parent');
        }

        if ($request) {
            $search = trim((string) $request->input('search', ''));
            if ($search !== '') {
                $query->where(function ($subQuery) use ($search) {
                    $subQuery->where('title', 'like', '%' . $search . '%')
                        ->orWhere('prompt', 'like', '%' . $search . '%');
                });
            }

            if ($request->boolean('favorite')) {
                $favoriteIds = Favourite::where('type', 'prompt')
                    ->where('user_id', auth()->id())
                    ->pluck('item_id');
                $query->whereIn('id', $favoriteIds);
            }

            $parentId = trim((string) $request->input('parent_id', ''));
            if ($parentId !== '') {
                $query->whereHas('category', function ($categoryQuery) use ($parentId) {
                    $categoryQuery->where('parent_id', $parentId);
                });
            }

            $childId = trim((string) $request->input('child_id', ''));
            if ($childId !== '') {
                $query->where('category_id', $childId);
            }
        }

        return $query;
    }

    protected function renderPromptList(Request $request, int $perPage = 12)
    {
        $prompts = $this->promptQueryForCurrentUser($request)->latest()->paginate($perPage);
        $favourites = Favourite::where('type', 'prompt')
            ->where('user_id', auth()->user()->id)
            ->get();

        return view('panel.user.openai_chat.components.prompt_library_list', ['promptData' => $prompts, 'favData' => $favourites])->render();
    }

    public function getAll(Request $request)
    {
        $perPage = (int) $request->input('per_page', 12);
        $perPage = max(6, min(30, $perPage));

        return $this->renderPromptList($request, $perPage);
    }

    public function addNew(Request $req)
    {
        $rules = [
            'title'  => 'required',
            'prompt' => 'required',
        ];

        if (Schema::hasTable('prompt_categories')) {
            $rules['category_id'] = [
                'nullable',
                Rule::exists('prompt_categories', 'id')->where(function ($query) {
                    $query->whereNotNull('parent_id')
                        ->where(function ($subQuery) {
                            $subQuery->whereNull('user_id')
                                ->orWhere('user_id', auth()->id());
                        });
                }),
            ];
        }

        $req->validate($rules);

        $showForAll = auth()->user()->isAdmin() ? $req->has('show_for_all') : false;

        $title = $req->title;
        $prompt = $req->prompt;

        $prompt_record = new Prompt([
            'user_id'      => auth()->user()->id,
            'title'        => $title,
            'prompt'       => $prompt,
            'show_for_all' => $showForAll,
        ]);

        if (Schema::hasColumn('prompt_library', 'category_id')) {
            $prompt_record->category_id = $req->input('category_id');
        }

        $prompt_record->save();

        return $this->renderPromptList($req);
    }

    public function createParentCategory(Request $request)
    {
        abort_unless(auth()->user()->isAdmin(), 403);
        abort_unless(Schema::hasTable('prompt_categories'), 404);

        $request->validate([
            'name' => 'required|string|max:255',
        ]);

        PromptCategory::firstOrCreate([
            'name'      => trim($request->name),
            'parent_id' => null,
        ], [
            'user_id' => auth()->id(),
        ]);

        return back();
    }

    public function createChildCategory(Request $request)
    {
        abort_unless(Schema::hasTable('prompt_categories'), 404);

        $request->validate([
            'parent_id' => 'required|exists:prompt_categories,id',
            'name'      => 'required|string|max:255',
        ]);

        $parent = PromptCategory::whereNull('parent_id')->findOrFail($request->parent_id);

        $userId = auth()->id();
        if (auth()->user()->isAdmin() && $request->boolean('shared_with_all')) {
            $userId = null;
        }

        PromptCategory::firstOrCreate([
            'name'      => trim($request->name),
            'parent_id' => $parent->id,
            'user_id'   => $userId,
        ]);

        return back();
    }

    public function deleteParentCategory(Request $request)
    {
        abort_unless(auth()->user()->isAdmin(), 403);
        abort_unless(Schema::hasTable('prompt_categories'), 404);

        $request->validate([
            'id' => 'required|exists:prompt_categories,id',
        ]);

        $parent = PromptCategory::whereNull('parent_id')->findOrFail($request->id);

        $childIds = PromptCategory::query()
            ->where('parent_id', $parent->id)
            ->pluck('id')
            ->all();

        $this->deletePromptsLinkedToCategories($childIds);

        PromptCategory::where('parent_id', $parent->id)->delete();
        $parent->delete();

        return response()->json(['status' => 'success']);
    }

    public function deleteChildCategory(Request $request)
    {
        abort_unless(Schema::hasTable('prompt_categories'), 404);

        $request->validate([
            'id' => 'required|exists:prompt_categories,id',
        ]);

        $category = PromptCategory::whereNotNull('parent_id')->findOrFail($request->id);

        if (! auth()->user()->isAdmin()) {
            abort_unless(
                $category->user_id !== null && (int) $category->user_id === (int) auth()->id(),
                403
            );
        }

        $this->deletePromptsLinkedToCategories([(int) $category->id]);

        $category->delete();

        return response()->json(['status' => 'success']);
    }

    public function importCsv(Request $request)
    {
        abort_unless(auth()->user()->isAdmin(), 403);
        abort_unless(Schema::hasTable('prompt_categories'), 404);

        $request->validate([
            'csv_file' => 'required|file|mimes:csv,txt',
        ]);

        $file = $request->file('csv_file');
        $handle = fopen($file->getRealPath(), 'r');

        if (!$handle) {
            return back()->withErrors(['csv_file' => 'Unable to read CSV file.']);
        }

        $headers = fgetcsv($handle);
        if (!$headers) {
            fclose($handle);

            return back()->withErrors(['csv_file' => 'CSV file is empty.']);
        }

        $headers = array_map(static fn ($header) => strtolower(trim((string) $header)), $headers);

        while (($row = fgetcsv($handle)) !== false) {
            $data = [];
            foreach ($headers as $index => $header) {
                $data[$header] = trim((string) ($row[$index] ?? ''));
            }

            $validator = Validator::make($data, [
                'parent_category' => 'required|string|max:255',
                'child_category'  => 'nullable|string|max:255',
                'title'           => 'required|string|max:255',
                'prompt'          => 'required|string',
                'show_for_all'    => 'nullable',
            ]);

            if ($validator->fails()) {
                continue;
            }

            $parent = PromptCategory::firstOrCreate([
                'name'      => $data['parent_category'],
                'parent_id' => null,
            ], [
                'user_id' => auth()->id(),
            ]);

            $child = null;
            if (!empty($data['child_category'])) {
                $child = PromptCategory::firstOrCreate([
                    'name'      => $data['child_category'],
                    'parent_id' => $parent->id,
                    'user_id'   => null,
                ]);
            }

            $showForAllValue = strtolower((string) ($data['show_for_all'] ?? '1'));
            $showForAll = in_array($showForAllValue, ['1', 'true', 'yes', 'y'], true);

            Prompt::create([
                'user_id'      => auth()->id(),
                'title'        => $data['title'],
                'prompt'       => $data['prompt'],
                'show_for_all' => $showForAll,
                'category_id'  => $child?->id,
            ]);
        }

        fclose($handle);

        return back();
    }

    public function csvTemplate()
    {
        abort_unless(auth()->user()->isAdmin(), 403);

        $csv = implode(',', ['parent_category', 'child_category', 'title', 'prompt', 'show_for_all']) . "\n";
        $csv .= implode(',', [
            '"Marketing"',
            '"Social Media"',
            '"Instagram Caption"',
            '"Write a short engaging caption for a product launch post."',
            '1',
        ]) . "\n";
        $csv .= implode(',', [
            '"Support"',
            '"Email"',
            '"Customer Follow-up"',
            '"Draft a polite follow-up email for a pending customer issue."',
            '0',
        ]) . "\n";

        return Response::make($csv, 200, [
            'Content-Type' => 'text/csv',
            'Content-Disposition' => 'attachment; filename="prompt-library-import-template.csv"',
        ]);
    }

    public function updateFav(Request $req)
    {
        $id = $req->id;

        $favourites = Favourite::where('type', 'prompt')
            ->where('item_id', $id)
            ->where('user_id', auth()->user()->id)
            ->get();

        if ($favourites->count() != 0) {
            $favourites->each->delete();
        } else {
            $favourite = new Favourite;
            $favourite->user_id = auth()->user()->id;
            $favourite->type = 'prompt';
            $favourite->item_id = $id;
            $favourite->save();
        }

        $favourites = Favourite::where('type', 'prompt')
            ->where('user_id', auth()->user()->id)
            ->get();

        return response()->json($favourites);
    }

    public function deletePrompt(Request $req)
    {
        $id = $req->id;

        $prompt = Prompt::findOrFail($id);
        abort_unless(
            $prompt->user_id === auth()->id() || auth()->user()->isAdmin(),
            403
        );

        $prompt->delete();

        return response()->json(['status' => 'success']);
    }
}
