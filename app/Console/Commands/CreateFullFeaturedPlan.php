<?php

namespace App\Console\Commands;

use App\Domains\Engine\Enums\EngineEnum;
use App\Enums\Introduction;
use App\Enums\Plan\FrequencyEnum;
use App\Models\Plan;
use App\Services\Common\MenuService;
use App\Services\Finance\PlanService;
use App\Support\PlanPerModelCreditMaps;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

class CreateFullFeaturedPlan extends Command
{
    protected $signature = 'plans:create-full-featured
                            {--name=Full Featured Plan : Plan display name}
                            {--price=0 : Plan price}
                            {--dry-run : Build plan data without saving}';

    protected $description = 'Create a subscription plan with all AI tools, features, templates, limits, and per-model credits';

    public function handle(): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $name = (string) $this->option('name');
        $price = (float) $this->option('price');

        $plan = Plan::createFreshPlan([
            'name'                        => $name,
            'price'                       => $price,
            'frequency'                   => FrequencyEnum::MONTHLY->value,
            'features'                    => '',
            'description'                 => '',
            'image_credits'               => 2000,
            'skills_limit'                => 5,
            'deep_research_request_limit' => 5,
            'multi_model_support'         => true,
            'model_council_support'       => true,
            'chatbot_human_agent'         => true,
            'chatbot_channels'            => [],
            'plan_ai_tools'               => $this->buildAllPlanAiTools(),
            'plan_features'               => $this->buildAllPlanFeatures(),
            'open_ai_items'               => $this->buildAllOpenAiItems(),
            'ai_models'                   => PlanPerModelCreditMaps::buildAiModels(EngineEnum::getNestedPlanLimits()),
        ]);

        $this->info($dryRun ? 'Dry run — plan would be created with:' : 'Creating plan with:');
        $this->table(
            ['Setting', 'Value'],
            [
                ['Name', $plan->name],
                ['Price', $plan->price],
                ['Image credits', $plan->image_credits],
                ['Skills limit', $plan->skills_limit],
                ['Deep research limit', $plan->deep_research_request_limit],
                ['Multi model support', $plan->multi_model_support ? 'yes' : 'no'],
                ['Model council support', $plan->model_council_support ? 'yes' : 'no'],
                ['AI tools enabled', count(array_filter((array) $plan->plan_ai_tools))],
                ['Plan features enabled', count(array_filter((array) $plan->plan_features))],
                ['OpenAI templates enabled', count(array_filter((array) $plan->open_ai_items))],
                ['Entity/model credit overrides', $this->countModelOverrides($plan->ai_models ?? [])],
            ]
        );

        if ($dryRun) {
            $this->warn('DRY RUN — plan was not saved.');

            return self::SUCCESS;
        }

        $plan->save();

        PlanService::clearCache();
        Cache::forget(MenuService::MENU_KEY);
        Cache::forget(MenuService::MENU_KEY . '_active');

        $this->newLine();
        $this->info("Plan created successfully (ID: {$plan->id}, name: \"{$plan->name}\").");

        return self::SUCCESS;
    }

    /**
     * All plan AI tool keys (sidebar + plan-only extension flags).
     *
     * @return array<string, bool>
     */
    private function buildAllPlanAiTools(): array
    {
        $fromMenu = array_column(MenuService::planAiToolsMenu(), 'key');

        $extras = [
            'deep_research',
            'ai_chat_pro_skills',
            'ai_chat_pro_smart_image',
            'ai_chat_pro_entity_highlight',
            'ai_chat_pro_highlight_to_ask',
            Introduction::AI_EXT_VOICE_CALL->value,
            'ai_product_shot',
            'ai_video',
            'photo_studio_extension',
            'ai_presentation',
            'ext_fashion_studio_dropdown',
            'ext_social_media_dropdown',
            'ai_web_chat_extension',
            'ext_ai_music_pro',
            'ai_influencer',
            'url_to_video',
            'viral_clips',
            'influencer_avatar',
        ];

        return array_fill_keys(array_unique(array_merge($fromMenu, $extras)), true);
    }

    /**
     * @return array<string, bool>
     */
    private function buildAllPlanFeatures(): array
    {
        $fromMenu = array_column(MenuService::planFeatureMenu(), 'key');

        $extras = [
            'api_keys',
            'brand_voice',
            'support',
            'integration',
            'custom_templates_extension',
            'chat_training_extension',
            'creative_suite',
            'ai_influencer',
            'url_to_video',
            'viral_clips',
            'influencer_avatar',
        ];

        return array_fill_keys(array_unique(array_merge($fromMenu, $extras)), true);
    }

    /**
     * Enable every OpenAI generator template on the plan.
     *
     * @return array<string, bool>
     */
    private function buildAllOpenAiItems(): array
    {
        $items = [];

        foreach (Plan::openAiGeneratorsValues() as $group) {
            foreach ($group as $item) {
                if (! empty($item['slug'])) {
                    $items[$item['slug']] = true;
                }
            }
        }

        return $items;
    }

    private function countModelOverrides(array $aiModels): int
    {
        $count = 0;

        foreach ($aiModels as $engineModels) {
            if (! is_array($engineModels)) {
                continue;
            }

            foreach ($engineModels as $model) {
                if (is_array($model) && isset($model['credit']) && (float) $model['credit'] > 0) {
                    $count++;
                }
            }
        }

        return $count;
    }
}
