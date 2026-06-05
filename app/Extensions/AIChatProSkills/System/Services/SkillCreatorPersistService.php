<?php

declare(strict_types=1);

namespace App\Extensions\AIChatProSkills\System\Services;

use App\Extensions\AIChatProSkills\System\Models\Skill;
use App\Models\User;

class SkillCreatorPersistService
{
    public function __construct(
        private SkillParserService $parser
    ) {}

    public function personalSkillsCount(User $user): int
    {
        return Skill::query()->active()->personal($user->id)->count();
    }

    public function userCanCreateMoreSkills(User $user): bool
    {
        if ($user->isAdmin()) {
            return true;
        }

        $limit = (int) ($user->skills_limit ?? 0);

        if ($limit <= 0) {
            return false;
        }

        return $this->personalSkillsCount($user) < $limit;
    }

    /**
     * @param  array<int, array{path: string, content: string}>  $files
     */
    public function createPersonalSkillFromFiles(User $user, array $files): ?Skill
    {
        if ($files === []) {
            return null;
        }

        if (! $this->userCanCreateMoreSkills($user)) {
            return null;
        }

        $skillMdContent = null;

        foreach ($files as $file) {
            if (strtoupper(basename($file['path'] ?? '')) === 'SKILL.MD') {
                $skillMdContent = $file['content'] ?? '';

                break;
            }
        }

        if ($skillMdContent === null || $skillMdContent === '') {
            return null;
        }

        $skillMdContent = trim((string) preg_replace('/<br\s*\/?>/i', "\n", $skillMdContent));

        $parsed = Skill::parseSkillMd($skillMdContent);

        if (! $this->parser->validateSchema($parsed)) {
            return null;
        }

        $parsed['instructions'] = $this->parser->sanitizeInstructions($parsed['instructions']);
        $slug = Skill::uniqueSlug($parsed['name'], $user->id);
        $bundledResources = $this->parser->storeSkillFiles($files, $user->id, $slug);

        $skill = Skill::query()->create([
            'user_id'           => $user->id,
            'name'              => $parsed['name'],
            'slug'              => $slug,
            'description'       => $parsed['description'] ?: $parsed['name'],
            'instructions'      => $parsed['instructions'],
            'bundled_resources' => ! empty($bundledResources) ? $bundledResources : null,
            'source'            => 'created',
            'is_public'         => false,
            'status'            => 'active',
        ]);

        if (! $user->belongsToMany(Skill::class, 'user_skills')->where('skills.id', $skill->id)->exists()) {
            $user->belongsToMany(Skill::class, 'user_skills')->attach($skill->id);
        }

        return $skill;
    }
}
