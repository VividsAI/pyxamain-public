<?php

declare(strict_types=1);

namespace App\Extensions\AIChatProSkills\System\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Str;
use Symfony\Component\Yaml\Exception\ParseException;
use Symfony\Component\Yaml\Yaml;

class Skill extends Model
{
    protected $fillable = [
        'user_id',
        'name',
        'slug',
        'description',
        'instructions',
        'bundled_resources',
        'source',
        'source_url',
        'is_public',
        'status',
    ];

    protected $casts = [
        'is_public'         => 'boolean',
        'bundled_resources' => 'array',
    ];

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'user_skills')
            ->withPivot('auto_use')
            ->withTimestamps();
    }

    public function scopePublic(Builder $query): Builder
    {
        return $query->where('is_public', true);
    }

    public function scopePersonal(Builder $query, int $userId): Builder
    {
        return $query->where('user_id', $userId)->where('is_public', false);
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('status', 'active');
    }

    /**
     * Get the relative storage path for this skill's files.
     */
    public function storagePath(): string
    {
        $owner = $this->user_id ?? 'public';

        return "skills/{$owner}/{$this->slug}";
    }

    /**
     * Get the absolute storage path for this skill's files.
     */
    public function absoluteStoragePath(): string
    {
        return storage_path('app/' . $this->storagePath());
    }

    /**
     * Generate a unique slug for the given name and user_id scope.
     */
    public static function uniqueSlug(string $name, ?int $userId = null): string
    {
        $slug = Str::slug($name);

        if ($slug === '') {
            $slug = 'skill';
        }

        $original = $slug;
        $counter = 1;

        $query = static::query()->where('slug', $slug);
        $exists = $userId === null
            ? $query->whereNull('user_id')->exists()
            : $query->where('user_id', $userId)->exists();

        while ($exists) {
            $slug = $original . '-' . $counter;
            $counter++;

            $query = static::query()->where('slug', $slug);
            $exists = $userId === null
                ? $query->whereNull('user_id')->exists()
                : $query->where('user_id', $userId)->exists();
        }

        return $slug;
    }

    /**
     * Parse a SKILL.md content string into structured data.
     *
     * @return array{name: string, description: string, instructions: string, bundled_resources: array|null}
     */
    public static function parseSkillMd(string $content): array
    {
        $content = trim(str_replace(["\r\n", "\r"], "\n", $content));
        $content = (string) preg_replace('/<br\s*\/?>/i', "\n", $content);

        $parsed = [
            'name'              => '',
            'description'       => '',
            'instructions'      => '',
            'bundled_resources' => null,
        ];

        if (preg_match('/^---\s*\n(.*?)\n---\s*\n?(.*)/s', $content, $matches)) {
            $frontmatterRaw = $matches[1];
            $body = trim($matches[2]);

            try {
                $frontmatter = Yaml::parse($frontmatterRaw);

                if (is_array($frontmatter)) {
                    $parsed['name'] = trim((string) ($frontmatter['name'] ?? ''));
                    $parsed['description'] = trim((string) ($frontmatter['description'] ?? ''));
                    $parsed['instructions'] = $body;

                    if (isset($frontmatter['bundled_resources'])) {
                        $parsed['bundled_resources'] = $frontmatter['bundled_resources'];
                    }
                }
            } catch (ParseException) {
                // YAML can fail on model-generated frontmatter; regex fallbacks below.
            }

            if ($parsed['name'] === '') {
                $parsed['name'] = self::extractFrontmatterField($frontmatterRaw, 'name')
                    ?: self::extractFrontmatterField($content, 'name');
            }

            if ($parsed['description'] === '') {
                $parsed['description'] = self::extractFrontmatterField($frontmatterRaw, 'description')
                    ?: self::extractFrontmatterField($content, 'description');
            }

            if ($parsed['instructions'] === '') {
                $parsed['instructions'] = $body;
            }
        } else {
            $parsed['name'] = self::extractFrontmatterField($content, 'name');
            $parsed['description'] = self::extractFrontmatterField($content, 'description');
            $stripped = trim((string) preg_replace('/^---\s*\n[\s\S]*?\n---\s*\n?/', '', $content, 1));
            $parsed['instructions'] = $stripped !== '' ? $stripped : trim($content);
        }

        return self::finalizeParsedSkill($parsed);
    }

    /**
     * @param  array{name: string, description: string, instructions: string, bundled_resources: array|null}  $parsed
     *
     * @return array{name: string, description: string, instructions: string, bundled_resources: array|null}
     */
    private static function finalizeParsedSkill(array $parsed): array
    {
        $parsed['name'] = trim($parsed['name']);
        $parsed['description'] = trim($parsed['description']);
        $parsed['instructions'] = trim($parsed['instructions']);

        if ($parsed['instructions'] === '' && $parsed['description'] !== '') {
            $parsed['instructions'] = $parsed['description'];
        }

        if ($parsed['instructions'] === '' && $parsed['name'] !== '') {
            $parsed['instructions'] = '# ' . $parsed['name'] . "\n\nApply the {$parsed['name']} skill instructions.";
        }

        if ($parsed['description'] === '' && $parsed['name'] !== '') {
            $parsed['description'] = $parsed['name'];
        }

        return $parsed;
    }

    private static function extractFrontmatterField(string $content, string $field): string
    {
        if (preg_match('/^' . preg_quote($field, '/') . ':\s*["\']([^"\']+)["\']/im', $content, $matches)) {
            return trim($matches[1]);
        }

        if (preg_match('/^' . preg_quote($field, '/') . ':\s*([^\n#]+)/im', $content, $matches)) {
            return trim($matches[1], " \t\"'");
        }

        return '';
    }
}
