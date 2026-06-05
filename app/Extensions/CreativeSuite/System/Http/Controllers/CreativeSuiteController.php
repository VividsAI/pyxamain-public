<?php

namespace App\Extensions\CreativeSuite\System\Http\Controllers;

use App\Extensions\CreativeSuite\System\Models\CreativeSuiteDocument;
use App\Http\Controllers\Controller;
use App\Models\OpenAIGenerator;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class CreativeSuiteController extends Controller
{
    public function __invoke(Request $request)
    {
        $openai = OpenAIGenerator::whereSlug('ai_image_generator')->firstOrFail();

        $perPage = $request->get('per_page', 15);
        $perPage = in_array($perPage, [10, 20, 30]) ? $perPage : 15;

        $documents = CreativeSuiteDocument::query()
            ->where('user_id', Auth::id())
            ->orderBy('created_at', 'desc')
            ->paginate($perPage)
            ->withQueryString();

        return view('creative-suite::index', compact(['documents', 'openai']));
    }
}
