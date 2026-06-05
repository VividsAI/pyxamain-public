<?php

namespace App\Console\Commands;

use App\Models\Plan;
use App\Services\Common\MenuService;
use App\Services\Finance\PlanService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

class EnablePlanCreativeSuiteAndAiChatImage extends Command
{
    protected $signature = 'plans:enable-creative-suite-ai-chat-image
                            {--dry-run : Preview changes without saving}
                            {--chunk=100 : Plans per batch}
                            {--plan= : Only update a single plan ID}';

    protected $description = 'Enable Creative Suite (plan_features) and Image Assistant ai_chat_pro_image_chat (plan_ai_tools) on all plans';

    private const FEATURE_CREATIVE_SUITE = 'creative_suite';

    private const TOOL_IMAGE_ASSISTANT = 'ai_chat_pro_image_chat';

    public function handle(): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $chunk = (int) $this->option('chunk');
        $planId = $this->option('plan');

        $this->info('Enabling Creative Suite and Image Assistant (ai_chat_pro_image_chat) on plans…');

        if ($dryRun) {
            $this->warn('DRY RUN — no changes will be saved.');
        }

        $query = Plan::query()->orderBy('id');

        if ($planId !== null && $planId !== '') {
            $query->where('id', (int) $planId);
        }

        $total = (clone $query)->count();

        if ($total === 0) {
            $this->warn('No plans matched.');

            return self::SUCCESS;
        }

        $updated = 0;
        $unchanged = 0;

        $query->chunkById($chunk, function ($plans) use ($dryRun, &$updated, &$unchanged) {
            foreach ($plans as $plan) {
                $planFeatures = (array) $plan->plan_features;
                $planAiTools = (array) $plan->plan_ai_tools;

                $needsUpdate = ($planFeatures[self::FEATURE_CREATIVE_SUITE] ?? false) !== true
                    || ($planAiTools[self::TOOL_IMAGE_ASSISTANT] ?? false) !== true;

                if (! $needsUpdate) {
                    $unchanged++;
                    $this->line("  Plan #{$plan->id} ({$plan->name}): already configured");

                    continue;
                }

                $this->line("  Plan #{$plan->id} ({$plan->name}):");

                if (($planFeatures[self::FEATURE_CREATIVE_SUITE] ?? false) !== true) {
                    $this->line('    plan_features.creative_suite: ' . json_encode($planFeatures[self::FEATURE_CREATIVE_SUITE] ?? null) . ' → true');
                }

                if (($planAiTools[self::TOOL_IMAGE_ASSISTANT] ?? false) !== true) {
                    $this->line('    plan_ai_tools.ai_chat_pro_image_chat: ' . json_encode($planAiTools[self::TOOL_IMAGE_ASSISTANT] ?? null) . ' → true');
                }

                if ($dryRun) {
                    $updated++;

                    continue;
                }

                $planFeatures[self::FEATURE_CREATIVE_SUITE] = true;
                $planAiTools[self::TOOL_IMAGE_ASSISTANT] = true;

                $plan->plan_features = $planFeatures;
                $plan->plan_ai_tools = $planAiTools;
                $plan->save();

                $updated++;
            }
        });

        if (! $dryRun && $updated > 0) {
            PlanService::clearCache();
            Cache::forget(MenuService::MENU_KEY);
            Cache::forget(MenuService::MENU_KEY . '_active');
            $this->info('Plan and menu caches cleared.');
        }

        $this->newLine();
        $this->info("Processed {$total} plan(s): {$updated} updated, {$unchanged} already configured.");

        return self::SUCCESS;
    }
}
