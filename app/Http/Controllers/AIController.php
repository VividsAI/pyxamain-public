<?php

namespace App\Http\Controllers;

use App\Domains\Engine\Enums\EngineEnum;
use App\Domains\Engine\Services\FalAIService;
use App\Domains\Engine\Services\KieAIImageService;
use App\Domains\Entity\Enums\EntityEnum;
use App\Domains\Entity\Facades\Entity;
use App\Enums\BedrockEngine;
use App\Extensions\Midjourney\System\Services\PiAPIService;
use App\Helpers\Classes\ApiHelper;
use App\Helpers\Classes\Helper;
use App\Helpers\Classes\RateLimiter;
use App\Helpers\Classes\RateLimiter\WordLimitRateLimiter;
use App\Models\Company;
use App\Models\OpenAIGenerator;
use App\Models\Product;
use App\Models\Setting;
use App\Models\SettingTwo;
use App\Models\Usage;
use App\Models\User;
use App\Models\UserOpenai;
use App\Services\Ai\OpenAI\Image\CreateImageEditService;
use App\Services\Ai\OpenAI\Image\CreateImageService;
use App\Services\Bedrock\BedrockRuntimeService;
use App\Services\Youtube\YoutubeTranscriptService;
use Exception;
use GuzzleHttp\Client;
use GuzzleHttp\Exception\GuzzleException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\File;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use JsonException;
use OpenAI;
use OpenAI\Exceptions\ErrorException as OpenAIErrorException;
use OpenAI\Laravel\Facades\OpenAI as FacadesOpenAI;
use RuntimeException;
use Throwable;

class AIController extends Controller
{
    protected BedrockRuntimeService $bedrockService;

    protected $client;

    protected $settings;

    protected $settings_two;

    public const LOADING_GIF = '/themes/default/assets/img/loading.svg';

    public const STORAGE_S3 = 's3';

    public const CLOUDFLARE_R2 = 'r2';

    private const UPLOAD_DISK = 'r2';

    private const RANDOM_STRING_LENGTH = 12;

    /** OpenAI Whisper API max upload size (25 MB). */
    private const WHISPER_MAX_FILE_SIZE_KB = 25600;

    public function __construct(BedrockRuntimeService $bedrockService)
    {
        $this->bedrockService = $bedrockService;
        $this->middleware(function (Request $request, $next) {
            ApiHelper::setOpenAiKey();

            return $next($request);
        });
        // Settings
        $this->settings = Setting::getCache();
        $this->settings_two = SettingTwo::getCache();
        set_time_limit(120);
    }

    /**
     * @throws Throwable
     * @throws GuzzleException
     * @throws JsonException
     */
    public function buildOutput(Request $request)
    {
        $prompt = '';
        $request->merge([
            'maximum_length' => $request->has('maximum_length') ? ($request->input('maximum_length') === 'undefined' ? null : $request->input('maximum_length')) : null,
        ]);
        if (setting('hide_output_length_option') !== 1 && $request->has('maximum_length')) {
            $request->validate([
                'maximum_length' => 'sometimes|present|nullable|integer|min:1',
            ]);
        }

        if ($request->has('number_of_results')) {
            $request->validate(['number_of_results' => 'sometimes|nullable|integer|min:1']);
        }

        $user = Auth::user();
        $image_generator = $request->image_generator;
        $post_type = $request->post_type;

        // SETTINGS
        $number_of_results = $request->number_of_results ?? 1;
        $maximum_length = $request->maximum_length ?? $this->settings->openai_max_input_length;
        $creativity = $request->creativity ?? $this->settings->openai_default_creativity;

        $language = $request->language;

        try {
            $language = explode('-', $language);
            if (count($language) > 1 && config('localization.supportedLocales.' . $language[0] . '.name')) {
                $ek = $language[1];
                $language = config('localization.supportedLocales.' . $language[0] . '.name');
                $language .= " $ek";
            } else {
                $language = $request->language;
            }
        } catch (Throwable $th) {
            $language = $request->language;
            Log::error($language);
        }

        $negative_prompt = $request->negative_prompt;
        $tone_of_voice = $request->tone_of_voice;
        if ($request->tone_of_voice_custom) {
            $tone_of_voice = $request->tone_of_voice_custom;
        }
        if (! $tone_of_voice) {
            $tone_of_voice = $this->settings->openai_default_tone_of_voice;
        }

        // POST GENERATOR
        if ($post_type === 'post_generator') {
            $description = $request->description;
            $prompt = "Write a post about $description. Maximum $maximum_length words. Creativity is $creativity between 0 and 1. Language is $language. Generate $number_of_results different posts. Tone of voice must be $tone_of_voice";
        }

        // POST TITLE GENERATOR
        if ($post_type === 'post_title_generator') {
            $your_description = $request->your_description;
            $prompt = "Post title about $your_description in language $language .Generate $number_of_results post titles. Tone $tone_of_voice.";
        }

        // ARTICLE GENERATOR
        if ($post_type === 'article_generator') {
            $article_title = $request->article_title;
            $focus_keywords = $request->focus_keywords;
            $prompt = "Generate article about $article_title. Focus on $focus_keywords. Maximum $maximum_length words. Creativity is $creativity between 0 and 1. Language is $language. Generate $number_of_results different articles. Tone of voice must be $tone_of_voice";
        }

        // SUMMARY GENERATOR SUMMARIZER SUMMARIZE TEXT
        if ($post_type === 'summarize_text') {
            $text_to_summary = $request->text_to_summary;
            $tone_of_voice = $request->tone_of_voice;
            if ($request->tone_of_voice_custom) {
                $tone_of_voice = $request->tone_of_voice_custom;
            }

            $prompt = "Summarize the following text: $text_to_summary in $language using a tone of voice that is $tone_of_voice. The summary should be no longer than $maximum_length words and set the creativity to $creativity in terms of creativity. Generate $number_of_results different summaries.";
        }

        // PRODUCT DESCRIPTION
        if ($post_type === 'product_description') {
            $product_name = $request->product_name;
            $description = $request->description;

            $prompt = "Write product description for $product_name. The language is $language. Maximum length is $maximum_length. Creativity is $creativity between 0 to 1. see the following information as a starting point: $description. Generate $number_of_results different product descriptions. Tone $tone_of_voice.";
        }

        // PRODUCT NAME
        if ($post_type === 'product_name') {
            $seed_words = $request->seed_words;
            $product_description = $request->product_description;

            $prompt = "Generate product names that will appeal to customers who are interested in $seed_words. These products should be related to $product_description. Maximum $maximum_length words. Creativity is $creativity between 0 and 1. Language is $language. Generate $number_of_results different product names. Tone of voice must be $tone_of_voice";
        }

        // TESTIMONIAL REVIEW GENERATOR
        if ($post_type === 'testimonial_review') {
            $subject = $request->subject;
            $prompt = "Generate testimonial for $subject. Include details about how it helped you and what you like best about it. Be honest and specific, and feel free to get creative with your wording Maximum $maximum_length words. Creativity is $creativity between 0 and 1. Language is $language. Generate $number_of_results different testimonials. Tone of voice must be $tone_of_voice";
        }

        // PROBLEM AGITATE SOLUTION
        if ($post_type === 'problem_agitate_solution') {
            $description = $request->description;

            $prompt = "Write Problem-Agitate-Solution copy for the $description. Maximum $maximum_length words. Creativity is $creativity between 0 and 1. Language is $language. problem-agitate-solution. Tone of voice must be $tone_of_voice Generate $number_of_results different Problem-Afitate-Solution.";
        }

        // BLOG SECTION
        if ($post_type === 'blog_section') {
            $description = $request->description;

            $prompt = " Write me blog section about $description. Maximum $maximum_length words. Creativity is $creativity between 0 and 1. Language is $language. Generate $number_of_results different blog sections. Tone of voice must be $tone_of_voice";
        }

        // BLOG POST IDEAS
        if ($post_type === 'blog_post_ideas') {
            $description = $request->description;

            $prompt = "Write blog post article ideas about $description. Maximum $maximum_length words. Creativity is $creativity between 0 and 1. Language is $language. Generate $number_of_results different blog post ideas. Tone of voice must be $tone_of_voice";
        }

        // BLOG INTROS
        if ($post_type === 'blog_intros') {
            $title = $request->title;
            $description = $request->description;

            $prompt = "Write blog post intro about title: $title. And the description is $description. Maximum $maximum_length words. Creativity is $creativity between 0 and 1. Language is $language. Generate $number_of_results different blog intros. Tone of voice must be $tone_of_voice";
        }

        // BLOG CONCLUSION
        if ($post_type === 'blog_conclusion') {
            $title = $request->title;
            $description = $request->description;

            $prompt = "Write blog post conclusion about title: $title. And the description is $description.Maximum $maximum_length words. Creativity is $creativity between 0 and 1. Language is $language. Generate $number_of_results different blog conclusions. Tone of voice must be $tone_of_voice";
        }

        // FACEBOOK ADS
        if ($post_type === 'facebook_ads') {
            $title = $request->title;
            $description = $request->description;

            $prompt = "Write facebook ads text about title: $title. And the description is $description. Maximum $maximum_length words. Creativity is $creativity between 0 and 1. Language is $language. Generate $number_of_results different facebook ads text. Tone of voice must be $tone_of_voice";
        }

        // YOUTUBE VIDEO DESCRIPTION
        if ($post_type === 'youtube_video_description') {
            $title = $request->title;

            $prompt = "write youtube video description about $title. Maximum $maximum_length words. Creativity is $creativity between 0 and 1. Language is $language. Generate $number_of_results different youtube video descriptions. Tone of voice must be $tone_of_voice";
        }

        // YOUTUBE VIDEO TITLE
        if ($post_type === 'youtube_video_title') {
            $description = $request->description;

            $prompt = "Craft captivating, attention-grabbing video titles about $description for YouTube rankings. Maximum $maximum_length words. Creativity is $creativity between 0 and 1. Language is $language. Generate $number_of_results different youtube video titles. Tone of voice must be $tone_of_voice";
        }

        // YOUTUBE VIDEO TAG
        if ($post_type === 'youtube_video_tag') {
            $title = $request->title;

            $prompt = "Generate tags and keywords about $title for youtube video. Maximum $maximum_length words. Creativity is $creativity between 0 and 1. Language is $language. Generate $number_of_results different youtube video tags. Tone of voice must be $tone_of_voice";
        }

        // INSTAGRAM CAPTIONS
        if ($post_type === 'instagram_captions') {
            $title = $request->title;

            $prompt = "Write instagram post caption about $title. Maximum $maximum_length words. Creativity is $creativity between 0 and 1. Language is $language. Generate $number_of_results different instagram captions. Tone of voice must be $tone_of_voice";
        }

        // INSTAGRAM HASHTAG
        if ($post_type === 'instagram_hashtag') {
            $keywords = $request->keywords;

            $prompt = "Write instagram hastags for $keywords. Maximum $maximum_length words. Creativity is $creativity between 0 and 1. Language is $language. Generate $number_of_results different instagram hashtags. Tone of voice must be $tone_of_voice";
        }

        // SOCIAL MEDIA POST TWEET
        if ($post_type === 'social_media_post_tweet') {
            $title = $request->title;

            $prompt = "Write in 1st person tweet about $title. Maximum $maximum_length words. Creativity is $creativity between 0 and 1. Language is $language. Generate $number_of_results different tweets. Tone of voice must be $tone_of_voice";
        }

        // SOCIAL MEDIA POST BUSINESS
        if ($post_type === 'social_media_post_business') {
            $company_name = $request->company_name;
            $provide = $request->provide;
            $description = $request->description;

            $prompt = "Write in company social media post, company name: $company_name. About: $description. Maximum $maximum_length words. Creativity is $creativity between 0 and 1. Language is $language. Generate $number_of_results different social media posts. Tone of voice must be $tone_of_voice";
        }

        // FACEBOOK HEADLINES
        if ($post_type === 'facebook_headlines') {
            $title = $request->title;
            $description = $request->description;

            $prompt = "Write Facebook ads title about title: $title. And description is $description. Maximum $maximum_length words. Creativity is $creativity between 0 and 1. Language is $language. Generate $number_of_results different facebook ads title. Tone of voice must be $tone_of_voice";
        }

        // GOOGLE ADS HEADLINES
        if ($post_type === 'google_ads_headlines') {
            $product_name = $request->product_name;
            $description = $request->description;
            $audience = $request->audience;

            $prompt = "Write Google ads headline product name: $product_name. Description is $description. Audience is $audience. Maximum $maximum_length words. Creativity is $creativity between 0 and 1. Language is $language. Generate $number_of_results different google ads headlines. Tone of voice must be $tone_of_voice";
        }

        // GOOGLE ADS DESCRIPTION
        if ($post_type === 'google_ads_description') {
            $product_name = $request->product_name;
            $description = $request->description;
            $audience = $request->audience;

            $prompt = "Write google ads description product name: $product_name. Description is $description. Audience is $audience. Maximum $maximum_length words. Creativity is $creativity between 0 and 1. Language is $language. Generate $number_of_results different google ads description. Tone of voice must be $tone_of_voice";
        }

        // CONTENT REWRITE
        if ($post_type === 'content_rewrite') {
            $contents = $request->contents;

            $prompt = "Rewrite content:  '$contents'. Maximum $maximum_length words. Creativity is $creativity between 0 and 1. Language is $language. Generate $number_of_results different rewrited content. Tone of voice must be $tone_of_voice";
        }

        // PARAGRAPH GENERATOR
        if ($post_type === 'paragraph_generator') {
            $description = $request->description;
            $keywords = $request->keywords;

            $prompt = "Generate one paragraph about:  '$description'. Keywords are $keywords. Maximum $maximum_length words. Creativity is $creativity between 0 and 1. Language is $language. Generate $number_of_results different paragraphs. Tone of voice must be $tone_of_voice";
        }

        // Pros & Cons
        if ($post_type === 'pros_cons') {
            $title = $request->title;
            $description = $request->description;

            $prompt = "Generate pros & cons about title:  '$title'. Description is $description. Maximum $maximum_length words. Creativity is $creativity between 0 and 1. Language is $language. Generate $number_of_results different pros&cons. Tone of voice must be $tone_of_voice";
        }

        // META DESCRIPTION
        if ($post_type === 'meta_description') {
            $title = $request->title;
            $description = $request->description;
            $keywords = $request->keywords;

            $prompt = "Generate website meta description site name: $title. Description is $description. Maximum $maximum_length words. Creativity is $creativity between 0 and 1. Language is $language. Generate $number_of_results different meta descriptions. Tone of voice must be $tone_of_voice";
        }

        // FAQ Generator (All datas)
        if ($post_type === 'faq_generator') {
            $title = $request->title;
            $description = $request->description;

            $prompt = "Answer like faq about subject: $title Description is $description. Maximum $maximum_length words. Creativity is $creativity between 0 and 1. Language is $language. Generate $number_of_results different faqs. Tone of voice must be $tone_of_voice";
        }

        // Email Generator
        if ($post_type === 'email_generator') {
            $subject = $request->subject;
            $description = $request->description;

            $prompt = "Write email about title: $subject, description: $description. Maximum $maximum_length words. Creativity is $creativity between 0 and 1. Language is $language. Generate $number_of_results different emails. Tone of voice must be $tone_of_voice";
        }

        // Email Answer Generator
        if ($post_type === 'email_answer_generator') {
            $description = $request->description;

            $prompt = "answer this email content: $description. Maximum $maximum_length words. Creativity is $creativity between 0 and 1. Language is $language. Generate $number_of_results different email answers. Tone of voice must be $tone_of_voice";
        }

        // Newsletter Generator
        if ($post_type === 'newsletter_generator') {
            $description = $request->description;
            $subject = $request->subject;
            $title = $request->title;

            $prompt = "generate newsletter template about product_title: $title, reason: $subject description: $description. Maximum $maximum_length words. Creativity is $creativity between 0 and 1. Language is $language. Generate $number_of_results different newsletter template. Tone of voice must be $tone_of_voice";
        }

        // Grammar Correction
        if ($post_type === 'grammar_correction') {
            $description = $request->description;

            $prompt = "Correct this to standard $language. Text is '$description'. Maximum $maximum_length words. Creativity is $creativity between 0 and 1. Language is $language. Generate $number_of_results different grammar correction. Tone of voice must be $tone_of_voice";
        }

        // TL;DR summarization
        if ($post_type === 'tldr_summarization') {
            $description = $request->description;

            $prompt = "$description. Tl;dr Maximum $maximum_length words. Creativity is $creativity between 0 and 1. Language is $language. Generate $number_of_results different tl;dr. Tone of voice must be $tone_of_voice";
        }

        if ($post_type === 'ai_rewriter') {
            $content_rewrite = $request->content_rewrite;
            $rewrite_mode = $request->rewrite_mode;

            $prompt = "Original Content: $content_rewrite.\n\n\nMust Rewrite content with $rewrite_mode mode differently with original content. Result language is $language \n";
        }

        if ($post_type === 'ai_image_generator') {
            $imageParam = $request->all();
        }

        if ($post_type === 'ai_video') {
            $videoParam = $request->all();
        }

        if ($post_type === 'ai_code_generator') {
            $description = $request->description;
            $code_language = $request->code_language;
            $prompt = "Write a code about $description, in $code_language";
        }

        $post = OpenAIGenerator::where('slug', $post_type)->first();

        if (! $post) {
            return response()->json([
                'status'  => 'error',
                'message' => __('Invalid post type.'),
            ], 404);
        }

        if ((int) $post->custom_template === 1) {
            $custom_template = OpenAIGenerator::find($request->openai_id);
            $prompt = $custom_template->prompt;

            if (! empty($request->description)) {
                $prompt .= ' customer prompt: [' . $request->description . ']';
            }

            foreach (json_decode($custom_template->questions, false, 512, JSON_THROW_ON_ERROR) as $question) {
                if (empty($question->name)) {
                    continue;
                }
                $question_name = '**' . $question->name . '**';
                $prompt = str_replace($question_name, $request[$question->name], $prompt);
            }

            $minimum_length = (int) $maximum_length * 0.9;

            $prompt .= " in $language language. Number of results should be $number_of_results.And exactly minimum length of $minimum_length.And exactly the maximum length of $maximum_length characters.";

            if ($creativity !== 'undefined') {
                $prompt .= " Creativity is $creativity between 0 and 1.";
            }
            if ($tone_of_voice !== 'undefined') {
                $prompt .= " Tone of voice must be $tone_of_voice.";
            }
        }

        if ($post->type === 'youtube') {
            $language = $request->language;
            $youtube_action = $request->youtube_action;
            if ($youtube_action === 'blog') {
                $prompt = "You are blog writer. Turn the given transcript text into a blog post in and translate to {$language} language. Group the content and create a subheading (with HTML-h2) for each group (without HTML body or head tags or backticks ```html). Maximum $maximum_length words. Creativity is $creativity between 0 and 1. Generate $number_of_results different articles. Tone of voice must be $tone_of_voice. Content:";
            } elseif ($youtube_action === 'short') {
                $prompt = "You are transcript editor. Make sense of the given content and explain the main idea. Your result must be in {$language} language. Creativity is $creativity between 0 and 1. Generate $number_of_results different articles. Tone of voice must be $tone_of_voice. Content:";
            } elseif ($youtube_action === 'list') {
                $prompt = "You are transcript editor. Make sense of the given content and make a list main ideas. Your result must be in {$language} language. Creativity is $creativity between 0 and 1. Generate $number_of_results different articles. Tone of voice must be $tone_of_voice. Content:";
            } elseif ($youtube_action === 'tldr') {
                $prompt = "You are transcript editor. Make short TLDR. Your result must be in {$language} language. Creativity is $creativity between 0 and 1. Generate $number_of_results different articles. Tone of voice must be $tone_of_voice. Content:";
            } elseif ($youtube_action === 'prons_cons') {
                $prompt = "You are transcript editor. Make short pros and cons. Your result must be in {$language} language. Creativity is $creativity between 0 and 1. Generate $number_of_results different articles. Tone of voice must be $tone_of_voice. Content:";
            }

            $videoUrl = $request->input('url') ?? $request->url ?? $request->input('youtube_url');

            $request->validate([
                'url' => 'required|url',
            ], [
                'url.required' => __('Please enter a YouTube video URL.'),
                'url.url'      => __('Please enter a valid URL.'),
            ]);

            $langCode = is_string($language) && strlen($language) <= 10 ? $language : 'en';
            $data = (new youtubeTranscriptService)
                ->getTranscript($videoUrl, $langCode);
            $transcripts = json_decode($data->content(), true);

            if (isset($transcripts['captions'])) {
                $prompt .= $transcripts['captions'] . "\n";
            } else {
                $message = $transcripts['error'] ?? __('There are no captions available in the video.');

                return response()->json([
                    'status'  => 'error',
                    'message' => $message,
                ], 401);
            }
        }

        if ($post->type === 'rss') {
            $language = $request->language;
            $prompt = "write blog post about {$request->title}. Group the content and create a subheading (with HTML-h2) for each group (without HTML body or head tags or backticks ```html).";
            $prompt .= "Your result must be in $language language. Number of results should be $number_of_results. And the maximum length of $maximum_length characters. Tone of voice must be $tone_of_voice. Creativity is $creativity between 0 and 1.";
        }

        // check if there is a company input included in the request
        if ($request->company) {
            $company = Company::find($request->company);
            $product = Product::find($request->product);
            if ($company) {
                if (! isset($prompt)) {
                    $prompt = '';
                }
                $type = $product?->type == 0 ? 'Service' : 'Product';
                $prompt .= ".\n Focus on my company and {$type}'s information: \n";
                // Company information
                if ($company->name) {
                    $prompt .= "The company's name is {$company->name}. ";
                }
                // explode industry
                $industry = explode(',', $company->industry);
                $count = count($industry);
                if ($count > 0) {
                    $prompt .= 'The company is in the ';
                    foreach ($industry as $index => $ind) {
                        $prompt .= $ind;
                        if ($index < $count - 1) {
                            $prompt .= ' and ';
                        }
                    }
                }

                if ($company->website) {
                    $prompt .= ". The company's website is {$company->website}. ";
                }

                if ($company->target_audience) {
                    $prompt .= "The company's target audience is: {$company->target_audience}. ";
                }
                if ($company->specific_instructions) {
                    $prompt .= "The company's specific instructions are: {$company->specific_instructions}. ";
                }
                if ($company->tagline) {
                    $prompt .= "The company's tagline is {$company->tagline}. ";
                }

                if ($company->description) {
                    $prompt .= "The company's description is {$company->description}. ";
                }
                if ($product) {
                    // Product information
                    if ($product->key_features) {
                        $prompt .= "The {$product->type}'s key features are {$product->key_features}. ";
                    }

                    if ($product->name) {
                        $prompt .= "The {$product->type}'s name is {$product->name}. \n";
                    }
                }
            }
        }

        return match ($post->type) {
            'text', 'rss', 'youtube' => $this->textOutput($prompt, $post, $creativity, $maximum_length, $number_of_results, $user),
            'code'     => $this->codeOutput($prompt, $post, $user),
            'image'    => $this->imageOutput($imageParam, $post, $user),
            'video'    => $this->videoOutput($videoParam),
            'audio'    => $this->audioOutput($request->file('file'), $post, $user),
            'isolator' => $this->audioIsolator($request->file('file'), $post, $user),
            default    => response()->json([
                'status'  => 'error',
                'message' => __('Invalid post type.'),
            ], 401),
        };
    }

    /**
     * @throws Exception
     */
    public function streamedTextOutput(Request $request): \Symfony\Component\HttpFoundation\StreamedResponse
    {
        $message_id = $request->input('message_id', null);
        $prompt = $request->input('prompt', null);
        $creativity = $request->input('creativity', null);
        $maximum_length = $request->input('maximum_length', null);
        $number_of_results = $request->input('number_of_results', null);
        $youtube_url = $request->input('youtube_url', null);
        $rss_image = $request->input('rss_image', null);
        $openAiMessage = UserOpenai::whereId($message_id)->first();
        $image_storage = $this->settings_two->ai_image_storage;
        $driver = Entity::driver();
        $driver->redirectIfNoCreditBalance();

        return response()->stream(function () use ($image_storage, $driver, $openAiMessage, $prompt, $creativity, $maximum_length, $number_of_results, $youtube_url, $rss_image) {
            try {
                if ($driver->enum()->value === EntityEnum::TEXT_DAVINCI_003->value) {
                    $stream = FacadesOpenAI::completions()->createStreamed([
                        'model'       => $driver->enum()->value,
                        'prompt'      => $prompt,
                        'temperature' => (float) $creativity,
                        'max_tokens'  => (int) $maximum_length,
                        'n'           => (int) $number_of_results,
                    ]);
                } else {
                    if ((int) $number_of_results > 1) {
                        $prompt .= ' number of results should be ' . (int) $number_of_results;
                    }
                    $stream = FacadesOpenAI::chat()->createStreamed([
                        'model'    => $driver->enum()->value,
                        'messages' => [['role' => 'user', 'content' => $prompt]],
                    ]);
                }
            } catch (Exception $exception) {
                $messageError = 'Error from API call. Please try again. If error persists, contact the system administrator with this message: ' . $exception->getMessage();
                echo "data: $messageError\n\n";
                flush();
                echo "data: [DONE]\n\n";
                flush();
                usleep(50000);
            }
            $total_used_tokens = 0;
            $output = '';
            $responsedText = '';
            if ($youtube_url) {
                $parsedUrl = parse_url($youtube_url);
                if (isset($parsedUrl['query'])) {
                    parse_str($parsedUrl['query'], $queryParameters);
                    if (isset($queryParameters['v'])) {
                        $video_id = $queryParameters['v'];
                    }
                }
                $video_thumbnail = sprintf('https://img.youtube.com/vi/%s/maxresdefault.jpg', $video_id);

                $contents = file_get_contents($video_thumbnail);
                $nameOfImage = "youtube-$video_id.jpg";

                // save file on local storage or aws s3
                Storage::disk('public')->put($nameOfImage, $contents);
                $path = '/uploads/' . $nameOfImage;

                if ($image_storage === self::STORAGE_S3) {
                    try {
                        $uploadedFile = new File(substr($path, 1));

                        $aws_path = Storage::disk('s3')->put('', $uploadedFile);
                        unlink(substr($path, 1));
                        $path = Storage::disk('s3')->url($aws_path);
                    } catch (Exception $e) {
                        return response()->json(['status' => 'error', 'message' => 'AWS Error - ' . $e->getMessage()]);
                    }
                }

                $output = "<img src=\"$path\" style=\"width:100%\"><br><br>";

                $total_used_tokens++;
                $needChars = 6000 - 1;
                $random_text = Str::random($needChars);
                echo 'data: ' . $output . '/**' . $random_text . "\n\n";
                flush();
                usleep(500);
            }
            if ($rss_image) {
                $contents = file_get_contents($rss_image);
                $nameOfImage = 'rss-' . Str::random(12) . '.jpg';
                Storage::disk('public')->put($nameOfImage, $contents);
                $path = '/uploads/' . $nameOfImage;
                if ($image_storage === self::STORAGE_S3) {
                    try {
                        $uploadedFile = new File(substr($path, 1));

                        $aws_path = Storage::disk('s3')->put('', $uploadedFile);
                        unlink(substr($path, 1));
                        $path = Storage::disk('s3')->url($aws_path);
                    } catch (Exception $e) {
                        return response()->json(['status' => 'error', 'message' => 'AWS Error - ' . $e->getMessage()]);
                    }
                }

                $output = "<img src=\"$path\" style=\"width:100%\"><br><br>";

                $total_used_tokens++;
                $needChars = 6000 - 1;
                $random_text = Str::random($needChars);
                echo 'data: ' . $output . '/**' . $random_text . "\n\n";
                // ob_flush();
                flush();
                usleep(500);
            }
            foreach ($stream as $response) {
                if ($driver->enum()->value === EntityEnum::TEXT_DAVINCI_003->value) {
                    if (isset($response->choices[0]->text)) {
                        $message = $response->choices[0]->text;
                        $messageFix = str_replace(["\r\n", "\r", "\n"], '<br/>', $message);
                        $output .= $messageFix;
                        $responsedText .= $message;
                        $total_used_tokens += countWords($messageFix);

                        $string_length = Str::length($messageFix);
                        $needChars = 6000 - $string_length;
                        $random_text = Str::random($needChars);
                        echo 'data: ' . $messageFix . '/**' . $random_text . "\n\n";
                        // ob_flush();
                        flush();
                        usleep(500);
                    }
                } else {
                    if (isset($response['choices'][0]['delta']['content'])) {
                        $message = $response['choices'][0]['delta']['content'];
                        $messageFix = str_replace(["\r\n", "\r", "\n"], '<br/>', $message);
                        $output .= $messageFix;
                        $responsedText .= $message;
                        $total_used_tokens += countWords($messageFix);

                        $string_length = Str::length($messageFix);
                        $needChars = 6000 - $string_length;
                        $random_text = Str::random($needChars);

                        echo 'data: ' . $messageFix . '/**' . $random_text . "\n\n";
                        flush();
                        usleep(500);
                    }
                }

                if (connection_aborted()) {
                    break;
                }
            }

            $openAiMessage->response = $responsedText;
            $openAiMessage->output = $output;
            $openAiMessage->hash = Str::random(256);
            $openAiMessage->credits = $total_used_tokens;
            $openAiMessage->words = 0;
            $openAiMessage->save();

            $driver->input($responsedText)->calculateCredit()->decreaseCredit();
            Usage::getSingle()->updateWordCounts($driver->calculate());

            echo 'data: [DONE]';
            echo "\n\n";
            flush();
            usleep(50000);
        }, 200, [
            'Cache-Control'     => 'no-cache',
            'X-Accel-Buffering' => 'no',
            'Content-Type'      => 'text/event-stream',
        ]);
    }

    public function textOutput($prompt, $post, $creativity, $maximum_length, $number_of_results, $user): JsonResponse
    {
        if (Helper::appIsDemo()) {
            $limiter = WordLimitRateLimiter::make('generator_ai_writer', 1500);

            $result = $limiter->checkAndRecordInput($prompt);

            if (! $result['allowed']) {
                return response()->json([
                    'type'            => 'error',
                    'status'          => 'error',
                    'message'         => __('You have reached the limit of AI Writer requests. Please try again later.'),
                    'word_count'      => $result['word_count'],
                    'remaining_words' => $result['remaining_words'],
                    'used_words'      => $result['used_words'],
                ], 429);
            }
        }

        $prompt = $this->applyPromptRules($prompt);

        // MySQL TEXT column max is 65,535 bytes; truncate stored value to avoid "Data too long" (full prompt still used for generation/response)
        $inputForDb = $this->truncateForTextColumn($prompt);

        $entry = UserOpenai::create([
            'team_id'   => $user->team_id,
            'title'     => request('title') ?: null,
            'slug'      => str()->random(7) . str($user?->fullName())->slug() . '-workbook',
            'user_id'   => $user->id,
            'openai_id' => $post->id,
            'input'     => $inputForDb,
            'response'  => null,
            'output'    => null,
            'hash'      => str()->random(256),
            'credits'   => 0,
            'words'     => 0,
            'model'		   => Entity::driver()->enum()?->value,
            'engine'	   => Entity::driver()->engine()?->value,
        ]);

        $message_id = $entry->id;
        $workbook = $entry;
        $inputPrompt = $prompt;
        $html = view('panel.user.openai.documents_workbook_textarea', compact('workbook'))->render();

        return response()->json(compact('message_id', 'html', 'creativity', 'maximum_length', 'number_of_results', 'inputPrompt'));
    }

    /**
     * @throws JsonException
     * @throws Exception
     */
    public function codeOutput($prompt, $post, $user): JsonResponse
    {
        set_time_limit(0);
        ini_set('memory_limit', '-1');
        ini_set('max_execution_time', 3600);

        if (Helper::appIsDemo()) {
            $limiter = WordLimitRateLimiter::make('generator_ai_code_generator', 2000);

            $result = $limiter->checkAndRecordInput($prompt);

            if (! $result['allowed']) {
                return response()->json([
                    'type'            => 'error',
                    'status'          => 'error',
                    'message'         => __('You have reached the limit of Code Generator requests. Please try again later.'),
                    'word_count'      => $result['word_count'],
                    'remaining_words' => $result['remaining_words'],
                    'used_words'      => $result['used_words'],
                ], 429);
            }
        }

        $driver = Entity::driver();
        $driver->redirectIfNoCreditBalance();
        if ($driver->enum()->value === EntityEnum::TEXT_DAVINCI_003->value) {
            $response = FacadesOpenAI::completions()->create([
                'model'      => $driver->enum()->value,
                'prompt'     => $prompt,
                'max_tokens' => (int) $this->settings->openai_max_output_length,
            ]);
        } else {
            $response = FacadesOpenAI::chat()->create([
                'model'    => $driver->enum()->value,
                'messages' => [
                    ['role' => 'user', 'content' => $prompt],
                ],
            ]);
        }
        $entry = new UserOpenai([
            'team_id'     => $user->team_id,
            'title'       => request('title') ?: null,
            'slug'        => Str::random(7) . Str::slug($user?->fullName()) . '-workbook',
            'user_id'     => Auth::id(),
            'openai_id'   => $post->id,
            'input'       => $prompt,
            'response'    => json_encode($response->toArray(), JSON_THROW_ON_ERROR),
        ]);

        if ($driver->enum()->value === EntityEnum::TEXT_DAVINCI_003->value) {
            $entry->output = $response['choices'][0]['text'];
        } else {
            $entry->output = $response->choices[0]->message->content;
        }
        $entry->hash = Str::random(256);
        $entry->credits = countWords($entry->output);
        $entry->words = 0;
        $entry->save();

        $driver->input($entry->output)->calculateCredit()->decreaseCredit();
        Usage::getSingle()->updateWordCounts($driver->calculate());

        $workbook = $entry;
        $html = view('panel.user.openai.documents_workbook_textarea', compact('workbook'))->render();
        $userOpenai = UserOpenai::where('user_id', Auth::id())->where('openai_id', $post->id)->orderBy('created_at', 'desc')->get();
        $openai = OpenAIGenerator::find($post->id);
        $html2 = view('panel.user.openai.components.generator_sidebar_table', compact('userOpenai', 'openai'))->render();

        return response()->json(compact('html', 'html2'));
    }

    /**
     * @throws Exception
     */
    public function chatImageOutput(Request $request): JsonResponse
    {
        $apiKey = $this->getOpenAiApiKey(Auth::user());
        config(['openai.api_key' => $apiKey]);
        set_time_limit(120);
        $driver = Entity::driver();

        $chkLmt = Helper::checkImageDailyLimit('generate_chat_image_output_lock');
        if ($chkLmt->getStatusCode() === 429) {
            return $chkLmt;
        }
        $history = $request->input('chatHistory');
        $client = OpenAI::factory()
            ->withApiKey($apiKey)
            ->withHttpClient(new \GuzzleHttp\Client)
            ->make();
        $completion = $client->chat()->create([
            'model'    => $driver->enum()->value,
            'messages' => [[
                'role'    => 'user',
                'content' => "Write what does user want to draw at the last moment of chat history. \n\n\nChat History: $history \n\n\n\n Result is 'Draw an image of ... ",
            ]],
        ]);

        $nameOfImage = Str::random(12) . '.png';
        $modelImage = $this->getDefaultOpenAiImageModel();
        $driver = Entity::driver($modelImage)->inputImageCount(1)->calculateCredit();
        $driver->redirectIfNoCreditBalance();
        $response = FacadesOpenAI::images()->create([
            'model'           => $modelImage->value,
            'prompt'          => $completion->choices[0]->message->content,
            'size'            => '1024x1024',
            'response_format' => 'b64_json',
        ]);
        $image_url = $response['data'][0]['b64_json'];
        $contents = base64_decode($image_url);
        // save file on local storage or aws s3
        Storage::disk('public')->put($nameOfImage, $contents);

        $path = '/uploads/' . $nameOfImage;

        if ($this->settings_two->ai_image_storage === self::STORAGE_S3) {

            try {
                $uploadedFile = new File(substr($path, 1));

                $aws_path = Storage::disk(self::STORAGE_S3)->put('', $uploadedFile);
                unlink(substr($path, 1));
                $path = Storage::disk(self::STORAGE_S3)->url($aws_path);
            } catch (Exception $e) {
                return response()->json(['status' => 'error', 'message' => 'AWS Error - ' . $e->getMessage()]);
            }
        }
        Usage::getSingle()->updateImageCounts($driver->calculate());
        $driver->decreaseCredit();

        return response()->json(['path' => $path]);
    }

    /**
     * @throws GuzzleException
     * @throws Exception
     */
    public function imageOutput($param, $post, $user): JsonResponse
    {
        $lockKey = 'generate_image_output_lock';

        $chkLmt = Helper::checkImageDailyLimit($lockKey);

        if ($chkLmt->getStatusCode() === 429) {
            Cache::lock($lockKey)->forceRelease();

            return $chkLmt;
        }

        $engineCheck = match ($param['image_generator']) {
            'flux-pro', 'ideogram', 'ideogram-v2', 'flux-pro-kontext', 'flux-pro/kontext/text-to-image', 'flux-2-flex', 'flux-2-flex/edit', 'nano-banana', 'nano-banana-pro', 'nano-banana-2', 'seedream/v4/text-to-image', 'pyxal', 'imagen4', 'flux/schnell', 'flux-pro/v1.1', 'flux-realism', 'fal-ai', 'xai/grok-imagine-image', 'xai/grok-imagine-image/edit', 'gpt-image-1.5/medium', 'gpt-image-1.5/high', 'gpt-image-1.5-text-to-image/medium', 'gpt-image-1.5-text-to-image/high', 'ideogram/v3-text-to-image/TURBO', 'ideogram/v3-text-to-image/BALANCED', 'ideogram/v3-text-to-image/QUALITY',
            'ideogram/character/turbo/1', 'ideogram/character/turbo/2', 'ideogram/character/turbo/3', 'ideogram/character/turbo/4',
            'ideogram/character/balanced/1', 'ideogram/character/balanced/2', 'ideogram/character/balanced/3', 'ideogram/character/balanced/4',
            'ideogram/character/quality/1', 'ideogram/character/quality/2', 'ideogram/character/quality/3', 'ideogram/character/quality/4',
            'google/imagen4-fast/1', 'google/imagen4-fast/2', 'google/imagen4-fast/3', 'google/imagen4-fast/4',
            'features/mj-api-fast' => EngineEnum::FAL_AI->value,
            EntityEnum::MIDJOURNEY->value => EngineEnum::PI_API->value,
            EntityEnum::GPT_IMAGE_1->value, EntityEnum::GPT_IMAGE_1_5->value => EngineEnum::OPEN_AI->value,
            'stable_diffusion'             => EngineEnum::STABLE_DIFFUSION->value,
            default                        => $param['image_generator'] ?? EngineEnum::OPEN_AI->value,
        };

        $deductedImageCredits = 0;
        $isUnlimitedImageCredit = false;

        try {
            $engine = EngineEnum::fromSlug($engineCheck);

            if ($param['image_generator'] === 'flux-pro-kontext' || $param['image_generator'] === EntityEnum::FLUX_PRO_KONTEXT_TEXT_TO_IMAGE->value) {
                $model = $this->getKontextModel();
            } elseif ($param['image_generator'] === 'nano-banana') {
                $model = EntityEnum::NANO_BANANA;
            } elseif ($param['image_generator'] === 'nano-banana-pro') {
                $resolution = strtoupper($param['resolution'] ?? '4K');
                $model = match ($resolution) {
                    '1K' => EntityEnum::NANO_BANANA_PRO_1K,
                    '2K' => EntityEnum::NANO_BANANA_PRO_2K,
                    default => EntityEnum::NANO_BANANA_PRO_4K,
                };
            } elseif ($param['image_generator'] === 'nano-banana-2') {
                $resolution = strtoupper($param['resolution'] ?? '4K');
                $model = match ($resolution) {
                    '1K' => EntityEnum::NANO_BANANA_2_1K,
                    '2K' => EntityEnum::NANO_BANANA_2_2K,
                    default => EntityEnum::NANO_BANANA_2_4K,
                };
            } elseif ($param['image_generator'] === EntityEnum::SEEDREAM_4->value) {
                $model = EntityEnum::SEEDREAM_4;
            } elseif ($param['image_generator'] === EntityEnum::GROK_IMAGINE_IMAGE->value) {
                $model = EntityEnum::GROK_IMAGINE_IMAGE;
            } elseif ($param['image_generator'] === EntityEnum::GROK_IMAGINE_IMAGE_EDIT->value) {
                $model = EntityEnum::GROK_IMAGINE_IMAGE_EDIT;
            } elseif ($param['image_generator'] === 'flux-2-flex') {
                $model = EntityEnum::FLUX_2_FLEX;
            } elseif ($param['image_generator'] === 'flux-2-flex/edit') {
                $model = EntityEnum::FLUX_2_FLEX_EDIT;
            } elseif ($param['image_generator'] === 'flux/schnell') {
                $model = EntityEnum::FLUX_SCHNELL;
            } elseif ($param['image_generator'] === 'flux-pro/v1.1') {
                $model = EntityEnum::FLUX_PRO_1_1;
            } elseif ($param['image_generator'] === 'flux-realism') {
                $model = EntityEnum::FLUX_REALISM;
            } elseif ($param['image_generator'] === 'fal-ai' && ! empty($param['fal_ai_model'])) {
                $model = EntityEnum::tryFrom($param['fal_ai_model']) ?? $this->getDefaultModel($engine);
            } elseif ($param['image_generator'] === 'pyxal') {
                // Pyxal uses PI_API engine
                $model = EntityEnum::PYXAL;
            } elseif (in_array($param['image_generator'], ['gpt-image-1.5/medium', 'gpt-image-1.5/high'], true)) {
                $model = $param['image_generator'] === 'gpt-image-1.5/high'
                    ? EntityEnum::GPT_IMAGE_15_I2I_HIGH
                    : EntityEnum::GPT_IMAGE_15_I2I_MEDIUM;
            } elseif (in_array($param['image_generator'], ['gpt-image-1.5-text-to-image/medium', 'gpt-image-1.5-text-to-image/high'], true)) {
                $model = $param['image_generator'] === 'gpt-image-1.5-text-to-image/high'
                    ? EntityEnum::GPT_IMAGE_15_T2I_HIGH
                    : EntityEnum::GPT_IMAGE_15_T2I_MEDIUM;
            } elseif (in_array($param['image_generator'], ['ideogram/v3-text-to-image/TURBO', 'ideogram/v3-text-to-image/BALANCED', 'ideogram/v3-text-to-image/QUALITY'], true)) {
                $model = match ($param['image_generator']) {
                    'ideogram/v3-text-to-image/TURBO' => EntityEnum::IDEOGRAM_V3_T2I_TURBO,
                    'ideogram/v3-text-to-image/QUALITY' => EntityEnum::IDEOGRAM_V3_T2I_QUALITY,
                    default => EntityEnum::IDEOGRAM_V3_T2I_BALANCED,
                };
            } elseif (str_starts_with((string) ($param['image_generator'] ?? ''), 'ideogram/character/')) {
                $model = EntityEnum::tryFrom($param['image_generator']) ?? EntityEnum::IDEOGRAM_CHARACTER_BALANCED_1;
            } elseif ($param['image_generator'] === EntityEnum::IMAGEN_4->value) {
                // Standard Imagen 4 (single-image model)
                $model = EntityEnum::IMAGEN_4;
            } elseif (str_starts_with((string) ($param['image_generator'] ?? ''), 'google/imagen4-fast/')) {
                $model = EntityEnum::tryFrom($param['image_generator']) ?? EntityEnum::IMAGEN_4_FAST_1;
            } elseif ($param['image_generator'] === EntityEnum::MJ_API_FAST->value) {
                $model = EntityEnum::MJ_API_FAST;
            } else {
                $model = $this->getDefaultModel($engine);
            }

            if(in_array($param['image_generator'], ['nano-banana', 'nano-banana-pro', 'nano-banana-2'], true)){
                $code = 'NB';
            }elseif($param['image_generator'] === 'pyxal'){
                $code = 'ZI';
            }elseif(in_array($param['image_generator'], ['gpt-image-1.5/medium', 'gpt-image-1.5/high', 'gpt-image-1.5-text-to-image/medium', 'gpt-image-1.5-text-to-image/high'], true)){
                $code = 'GI';
            }elseif(in_array($param['image_generator'], ['ideogram/v3-text-to-image/TURBO', 'ideogram/v3-text-to-image/BALANCED', 'ideogram/v3-text-to-image/QUALITY'], true)){
                $code = 'IV3';
            }elseif(str_starts_with((string) ($param['image_generator'] ?? ''), 'ideogram/character/')){
                $code = 'ICHAR';
            }elseif($param['image_generator'] === EntityEnum::IMAGEN_4->value){
                $code = 'IM4';
            }elseif(str_starts_with((string) ($param['image_generator'] ?? ''), 'google/imagen4-fast/')){
                $code = 'IM4F';
            }elseif($param['image_generator'] === EntityEnum::MJ_API_FAST->value){
                $code = 'MJAPI';
            }elseif(in_array($param['image_generator'], [EntityEnum::GROK_IMAGINE_IMAGE->value, EntityEnum::GROK_IMAGINE_IMAGE_EDIT->value], true)){
                $code = 'GRK';
            }else{
                $code = $this->getEngineCode($engine, $param['image_generator'] ?? null);
            }

            $number_of_images = (int) $param['image_number_of_images'];

            if ($param['image_generator'] === 'ideogram' || $param['image_generator'] === 'ideogram-v2') {
                $model = EntityEnum::IDEOGRAM;
            }

            if ($param['image_generator'] === 'gpt-image-1') {
                $model = EntityEnum::GPT_IMAGE_1;
            }

            if ($param['image_generator'] === 'gpt-image-1.5' || $param['image_generator'] === 'gpt-image-1-5') {
                $model = EntityEnum::GPT_IMAGE_1_5;
            }

            $driver = Entity::driver($model)->forUser($user)->inputImageCount($number_of_images);
      
            $creditResult = $this->checkAndDeductImageCredits($model, $user, $number_of_images);
            if ($creditResult['error'] !== null) {
                return response()->json(['status' => 'error', 'message' => $creditResult['error']], 402);
            }
            $isUnlimitedImageCredit = (bool) ($creditResult['isUnlimited'] ?? false);
            $deductedImageCredits = $creditResult['deductedAmount'];

            $apiKey = $this->getOpenAiApiKey($user);

            config(['openai.api_key' => $apiKey]);

            set_time_limit(120);

            $entries = [];
            $creditCostPerImage = (!$isUnlimitedImageCredit && $number_of_images > 0)
                ? (int) ceil($deductedImageCredits / max(1, $number_of_images))
                : 0;
            for ($i = 0; $i < $number_of_images; $i++) {
                $imageDetails = $this->processImageGeneration($engine, $model, $param);
                $savePath = $this->saveImageOutputToStorage($imageDetails);
                $entry = $this->saveEntryToDatabase($imageDetails, $user, $post, $code, $savePath, $model, $creditCostPerImage, $isUnlimitedImageCredit);
                $entry->img_id = 'img-' . $entry->response . '-' . $entry->id;
                $entries[] = $entry;
            }

            Usage::getSingle()->updateImageCounts($driver->calculate());

            Cache::lock($lockKey)->release();

            return response()->json([
                'requestId'     => $imageDetails['requestId'] ?? null,
                'status'        => 'success',
                'images'        => $entries,
                'nameOfImage' 	 => $imageDetails['nameOfImage'],
                'image_storage' => $this->settings_two->ai_image_storage,
                'image_credits' => (int) ($user->refresh()->image_credits ?? 0),
            ]);
        } catch (Exception $e) {
            if (! $isUnlimitedImageCredit && $deductedImageCredits > 0) {
                $user->increment('image_credits', $deductedImageCredits);
            }

            if (! empty($entries) && Schema::hasColumn('user_openai', 'video_credits_restored_at')) {
                foreach ($entries as $entry) {
                    $entry->forceFill([
                        'video_credits_restored_at' => now(),
                    ])->saveQuietly();
                }
            }

            return response()->json(['status' => 'error', 'message' => $e->getMessage()]);
        } finally {
            Cache::lock($lockKey)->forceRelease();
        }
    }

    public function getKontextModel(): EntityEnum
    {
        $imageSrc = request('image_src');

        if ($imageSrc === null) {
            return EntityEnum::FLUX_PRO_KONTEXT_TEXT_TO_IMAGE;
        }

        if (is_array($imageSrc)) {
            return count($imageSrc) === 1 ? EntityEnum::FLUX_PRO_KONTEXT : EntityEnum::FLUX_PRO_KONTEXT_MAX_MULTI;
        }

        return EntityEnum::FLUX_PRO_KONTEXT_TEXT_TO_IMAGE;
    }

    /**
     * @throws GuzzleException
     * @throws Exception
     */
    public function videoOutput($param): JsonResponse
    {
        set_time_limit(120);
        $imageToVideoModel = EntityEnum::IMAGE_TO_VIDEO;
        $driver = Entity::driver($imageToVideoModel)->inputVideoCount(1)->calculateCredit();
        $driver->redirectIfNoCreditBalance();

        $init_image = file_get_contents($param['image_src']);
        $nameOfImage = Str::random(12) . '.png';

        Storage::disk('public')->put($nameOfImage, $init_image);
        $path = '/uploads/' . $nameOfImage;
        if ($this->settings_two->ai_image_storage === self::STORAGE_S3) {
            try {
                $uploadedFile = new File(substr($path, 1));

                $aws_path = Storage::disk(self::STORAGE_S3)->put('', $uploadedFile);
                unlink(substr($path, 1));
                $path = Storage::disk(self::STORAGE_S3)->url($aws_path);
            } catch (Exception $e) {
                return response()->json(['status' => 'error', 'message' => 'AWS Error - ' . $e->getMessage()]);
            }
        }
        $seed = $param['seed'];
        $cfg_scale = $param['cfg_scale'];
        $motion_bucket_id = $param['motion_bucket_id'];

        $stableDiffusionKey = $this->getStableApiKey();
        if (empty($stableDiffusionKey)) {
            return response()->json(['status' => 'error', 'message' => __('You must provide a StableDiffusion API Key.')]);
        }

        $client = new Client([
            'base_uri' => 'https://api.stability.ai/v2beta/',
            'headers'  => [
                'content-type'  => 'multipart/form-data',
                'Authorization' => 'Bearer ' . $stableDiffusionKey,
            ],
        ]);

        $payload = [
            'image'            => $init_image,
            'cfg_scale'        => $cfg_scale,
            'seed'             => $seed,
            'motion_bucket_id' => $motion_bucket_id,
        ];

        $multipart = [];
        foreach ($payload as $key => $value) {
            if ($key === 'image') {
                $multipart[] = ['name' => $key, 'contents' => $value, 'filename' => 'image.png'];
            } else {
                $multipart[] = ['name' => $key, 'contents' => $value];
            }
        }
        $payload = $multipart;

        try {
            $response = $client->post($imageToVideoModel->value, [
                'multipart' => $payload,
            ]);
        } catch (RequestException|Exception $e) {
            if ($e->hasResponse()) {
                $errorMessage = $e->getResponse()->getBody()->getContents();
                $errorData = json_decode($errorMessage);
                $error = $errorData['message'] ?? $errorMessage;

                throw new RuntimeException($error);
            }

            throw new RuntimeException($e->getMessage());
        }

        $body = $response->getBody();
        if ($response->getStatusCode() === 200) {
            $driver->decreaseCredit();

            return response()->json(['status' => 'success', 'id' => json_decode($body, false, 512, JSON_THROW_ON_ERROR)->id, 'sourceUrl' => $path]);
        }

        if ($body->status === 'error') {
            $message = $body->message;
        } else {
            $message = __('Failed, Try Again');
        }

        return response()->json(['status' => 'error', 'message' => $message]);
    }

    /**
     * @throws guzzleException
     *                         this function only for check progress, no need to decrease the credit
     */
    public function checkVideoProgress(Request $request): JsonResponse
    {
        $resultId = $request->id;
        $user = Auth::user();
        $stableDiffusionKey = $this->getStableApiKey();
        $client = new Client([
            'base_uri' => 'https://api.stability.ai/v2beta/image-to-video/result/' . $resultId,
            'headers'  => [
                'Accept'        => 'video/*',
                'Authorization' => 'Bearer ' . $stableDiffusionKey,
            ],
        ]);

        try {
            $response = $client->request('GET');
            if ($response->getStatusCode() === 200) {
                $fileContents = $response->getBody()->getContents();
                $nameOfImage = 'image-to-video-' . Str::random(12) . '.mp4';
                Storage::disk('public')->put($nameOfImage, $fileContents);
                $path = 'uploads/' . $nameOfImage;
                $imageStorage = $this->settings_two->ai_image_storage;
                if ($imageStorage === self::STORAGE_S3) {
                    try {
                        $uploadedFile = new File($path);
                        $aws_path = Storage::disk(self::STORAGE_S3)->put('', $uploadedFile);
                        unlink($path);
                        $path = Storage::disk(self::STORAGE_S3)->url($aws_path);
                    } catch (Exception $e) {
                        return response()->json(['status' => 'error', 'message' => 'AWS Error - ' . $e->getMessage()]);
                    }
                }
                $entry = UserOpenai::create([
                    'team_id'   => $user->team_id,
                    'title'     => __('New Video'),
                    'slug'      => Str::random(7) . Str::slug($user?->fullName()) . '-workbsook',
                    'user_id'   => Auth::id(),
                    'openai_id' => OpenAIGenerator::where('slug', 'ai_video')->first()->id,
                    'input'     => $request->url,
                    'response'  => 'VIDEO',
                    'output'    => $imageStorage === self::STORAGE_S3 ? $path : '/' . $path,
                    'hash'      => Str::random(256),
                    'credits'   => 5,
                    'words'     => 0,
                    'storage'   => $imageStorage === self::STORAGE_S3 ? UserOpenai::STORAGE_AWS : UserOpenai::STORAGE_LOCAL,
                    'payload'   => request()?->all(),
                    'engine'	   => EngineEnum::STABLE_DIFFUSION?->value,
                ]);

                return response()->json(['status' => 'finished', 'url' => $path, 'video' => $entry]);
            }

            if ($response->getStatusCode() === 202) {
                return response()->json(['success', 'status' => 'in-progress']);
            }
        } catch (Exception $e) {
            return response()->json(['status' => 'error', 'message' => $e->getMessage()]);
        }

        return response()->json(['status' => 'error', 'message' => __('Failed, Try Again')]);
    }

    /**
     * @throws Throwable
     * @throws JsonException
     */
    public function audioOutput($file, $post, $user): JsonResponse
    {
        request()->validate([
            'file' => 'required|file|max:' . self::WHISPER_MAX_FILE_SIZE_KB,
        ]);

        if (Helper::appIsDemo()) {
            $clientIp = Helper::getRequestIp();
            $rateLimiter = new RateLimiter('ai_speech_to_text_rate_limit', 1);

            if (! $rateLimiter->attempt($clientIp)) {
                return response()->json([
                    'status'  => 'error',
                    'message' => __('You have reached the daily limit for AI Speech to Text  requests. Please try again tomorrow.'),
                ], 429);
            }
        }

        $driver = Entity::driver(EntityEnum::WHISPER_1);
        $driver->redirectIfNoCreditBalance();
        $path = 'uploads/audio/';
        $file_name = Str::random(4) . '-' . Str::slug($user?->fullName()) . '-audio.' . $file->guessExtension();

        // Audio Extension Control
        $audioTypes = ['mp3', 'mp4', 'mpeg', 'mpga', 'm4a', 'wav', 'webm'];
        if (! in_array(Str::lower($file->guessExtension()), $audioTypes)) {
            $data = [
                'errors' => ['Invalid extension, accepted extensions are mp3, mp4, mpeg, mpga, m4a, wav, and webm.'],
            ];

            return response()->json($data, 419);
        }

        $file->move($path, $file_name);
        $fullPath = $path . $file_name;

        try {
            $response = FacadesOpenAI::audio()->transcribe([
                'file'            => fopen($fullPath, 'rb'),
                'model'           => EntityEnum::WHISPER_1->value,
                'response_format' => 'verbose_json',
            ]);
        } catch (OpenAIErrorException $e) {
            @unlink($fullPath);

            $message = str_contains($e->getMessage(), 'Maximum content size limit')
                ? __('Audio file exceeds the 25 MB limit. Please upload a smaller file.')
                : __('Speech to text failed. Please try again.');

            return response()->json([
                'status'  => 'error',
                'errors'  => [$message],
                'message' => $message,
            ], 413);
        } catch (Throwable $e) {
            @unlink($fullPath);
            Log::error('Speech to text failed', ['exception' => $e]);

            return response()->json([
                'status'  => 'error',
                'errors'  => [__('Speech to text failed. Please try again.')],
                'message' => __('Speech to text failed. Please try again.'),
            ], 500);
        }

        $text = $response->text;

        UserOpenai::create([
            'team_id'   => $user->team_id,
            'title'     => request('title') ?: null,
            'slug'      => Str::random(7) . Str::slug($user?->fullName()) . '-speech-to-text-workbook',
            'user_id'   => $user->id,
            'openai_id' => $post->id,
            'input'     => $fullPath,
            'response'  => json_encode($response->toArray(), JSON_THROW_ON_ERROR),
            'output'    => $text,
            'hash'      => Str::random(256),
            'credits'   => countWords($text),
            'words'     => countWords($text),
            'model' 	   => EntityEnum::WHISPER_1->value,
            'engine' 	  => EntityEnum::WHISPER_1->engine()->value,
        ]);

        $driver->input($text)->calculateCredit()->decreaseCredit();
        Usage::getSingle()->updateWordCounts($driver->calculate());

        $userOpenai = UserOpenai::where('user_id', Auth::id())->where('openai_id', $post->id)->orderBy('created_at', 'desc')->get();
        $openai = OpenAIGenerator::find($post->id);
        $html2 = view('panel.user.openai.components.generator_sidebar_table', compact('userOpenai', 'openai'))->render();

        return response()->json(compact('html2'));
    }

    /**
     * @throws \GuzzleHttp\Exception\GuzzleException
     * @throws Throwable
     * @throws JsonException
     */
    public function audioIsolator($file, $post, $user): JsonResponse
    {
        $voiceTypes = ['ogg', 'mp3', 'mp4', 'mpeg', 'mpga', 'm4a', 'wav', 'webm'];
        if (! in_array(Str::lower($file->guessExtension()), $voiceTypes)) {
            $data = [
                'errors' => ['Invalid extension, accepted extensions are mp3, mp4, mpeg, mpga, m4a, wav, and webm.'],
            ];

            return response()->json($data, 419);
        }

        set_time_limit(3000);
        $driver = Entity::driver(EntityEnum::ISOLATOR);
        $driver->redirectIfNoCreditBalance();

        $apiKey = $this->settings_two->elevenlabs_api_key;
        if (empty($apiKey)) {
            return response()->json([
                'type'   => 'error',
                'errors' => [__('Elevenlabs API key is required.')],
            ], 401);
        }

        $mp3File = $file->getRealPath();
        $mp3FileName = $file->guessExtension();
        $client = new Client;
        $response = $client->request('POST', 'https://api.elevenlabs.io/v1/audio-isolation', [
            'headers' => [
                'xi-api-key' => $apiKey,
            ],
            'multipart' => [
                [
                    'name'     => 'audio',
                    'contents' => fopen($mp3File, 'rb'),
                    'filename' => $mp3FileName,
                ],
            ],
            'timeout' => 3000,
        ]);
        $resAudio = $response->getBody();
        $characterCost = $response->getHeader('character-cost');
        $characters = max($characterCost[0], 0);

        $driver->input($characters)->calculateCredit()->decreaseCredit();
        Usage::getSingle()->updateWordCounts($driver->calculate());

        $audioName = $user->id . '-' . Str::random(20) . '.mp3';
        Storage::disk('public')->put($audioName, $resAudio);

        $langsAndVoices['language'][] = 'en-US';
        $langsAndVoices['voices'][] = $audioName;

        UserOpenai::create([
            'team_id'   => $user->team_id,
            'output'    => $audioName,
            'input'     => $audioName,
            'title'     => request('title') ?: __('Isolated Voice'),
            'openai_id' => $post->id,
            'slug'      => Str::random(20) . Str::slug($user?->fullName()) . '-isolated-voice',
            'user_id'   => $user->id,
            'hash'      => Str::random(256),
            'credits'   => $characters,
            'response'  => json_encode($langsAndVoices, JSON_THROW_ON_ERROR),
            'model' 	   => EntityEnum::ISOLATOR->value,
            'engine' 	  => EntityEnum::ISOLATOR->engine()->value,
        ]);
        $userOpenai = UserOpenai::where('user_id', Auth::id())->where('openai_id', $post->id)->orderBy('created_at', 'desc')->paginate(10);
        $userOpenai->withPath(route('dashboard.user.openai.generator', 'ai_voice_isolator'));
        $openai = OpenAIGenerator::where('id', $post->id)->first();
        $html2 = view('panel.user.openai.components.generator_sidebar_table', compact('userOpenai', 'openai'))->render();

        return response()->json(compact('html2'));
    }

    public function messageTitleSave(Request $request): JsonResponse
    {
        if (! $request['message_id'] || ! $request['title']) {
            return response()->json([
                'status'  => 'error',
                'message' => __('Title is required'),
            ], 400);
        }

        $entry = UserOpenai::find($request->message_id);

        if (! $entry) {
            return response()->json([
                'status'  => 'error',
                'message' => __('Entry not found'),
            ], 404);
        }

        $entry->title = request('title');
        $entry->save();

        return response()->json([
            'status'  => 'success',
            'message' => __('Title updated'),
        ]);
    }

    /**
     * @throws Exception
     */
    public function lowGenerateSave(Request $request): JsonResponse
    {
        $user = Auth::user();
        $response = $request->response;
        $total_user_tokens = countWords($response);

        $entry = UserOpenai::find($request->message_id);
        if (! $entry) {
            $entry = UserOpenai::create([
                'user_id'   => $user?->id,
                'input'     => $response,
                'hash'      => str()->random(256),
                'team_id'   => $user?->team_id,
                'slug'      => str()->random(7) . str($user?->fullName())->slug() . '-workbook',
                'openai_id' => $request->openai_id ?? 1,
                'model'		   => Entity::driver()->enum()?->value,
                'engine'	   => Entity::driver()->engine()?->value,
            ]);
        }
        $entry->title = request('title') ?: null;
        $entry->credits = $total_user_tokens;
        $entry->words = $total_user_tokens;
        $entry->response = $response;
        $entry->output = $response;
        $entry->save();

        $reSave = $request->boolean('resave', false);
        if (! $reSave) {
            Entity::driver()->input($response)->calculateCredit()->decreaseCredit();
        }

        return response()->json([
            'status' => 'success',
            'entry'  => $entry->only(['id', 'slug']),
        ]);
    }

    public function lazyLoadImage(Request $request): JsonResponse
    {
        $items_per_page = 5;
        $offset = $request->get('offset', 0);
        $post_type = $request->get('post_type');
        $post = OpenAIGenerator::where('slug', $post_type)->first();

        $all_images = UserOpenai::where('user_id', Auth::id())
            ->where('openai_id', $post->id)
            ->when($post_type === 'ai_image_generator' && Schema::hasColumn('user_openai', 'is_fashion_studio'), function ($query) {
                $query->where('is_fashion_studio', false);
            });

        $all_images_count = $all_images->count();
        $current_images_list = $all_images->orderBy('created_at', 'desc')
            ->skip($offset)
            ->take($items_per_page)
            ->get();
        $thumbnails = [];
        foreach ($current_images_list as $image) {
            // Generate thumbnail URL using your existing method
            $thumbnailUrl = ThumbImage($image->output);
            // Append the image object with thumbnail URL to the array
            $imageWithThumbnail = $image->toArray(); // Convert the image object to an array
            $imageWithThumbnail['thumbnail'] = $thumbnailUrl; // Add thumbnail URL to the array
            $thumbnails[] = $imageWithThumbnail; // Append the modified array to the thumbnails array
        }

        return response()->json([
            'images'          => $thumbnails,
            'count_current'   => $current_images_list->count() + $offset,
            'count_remaining' => $all_images_count - ($current_images_list->count() + $offset),
            'count_all'       => $all_images_count,
        ]);
    }

    public function updateWriting(Request $request)
    {
        $driver = Entity::driver();
        $driver->redirectIfNoCreditBalance();

        $user = $request->user();

        $content = $request->get('content');
        $prompt = $request->prompt;

        if (empty($content)) {
            return response()->json(['result' => '']);
        }

        ApiHelper::setOpenAiKey();
        $detect = FacadesOpenAI::chat()->create([
            'model'    => $driver->enum()->value,
            'messages' => [
                [
                    'role'    => 'system',
                    'content' => 'You are a helpful language detection assistant. Must detect the content language and return it only ' . app()->getLocale() . ' language code. For example: "en_US"',
                ],
                [
                    'role'    => 'user',
                    'content' => "$prompt\n\nContent: \"$content\"",
                ],
            ],
        ]);

        $languageCode = $detect->choices[0]->message->content;

        $completion = FacadesOpenAI::chat()->create([
            'model'    => $driver->enum()->value,
            'messages' => [
                [
                    'role'    => 'system',
                    'content' => 'You are a helpful assistant. You must response only with answer. Response language must be: ' . $languageCode,
                ],
                [
                    'role'    => 'user',
                    'content' => "$prompt\n\nContent: \"$content\"",
                ],
            ],
        ]);

        $content = $completion->choices[0]->message->content;
        $driver->input($content)->calculateCredit()->decreaseCredit();
        Usage::getSingle()->updateWordCounts($driver->calculate());

        return response()->json(['result' => $completion->choices[0]->message->content]);
    }

    public function reWrite()
    {
        $user = Auth::user();
        $apiUrl = base64_encode('https://api.openai.com/v1/chat/completions');
        if ($this->settings_two->openai_default_stream_server == 'backend') {
            $apikeyPart1 = base64_encode(rand(1, 100));
            $apikeyPart2 = base64_encode(rand(1, 100));
            $apikeyPart3 = base64_encode(rand(1, 100));
        } else {
            $apiKey = $this->getOpenAiApiKey($user);
            $len = strlen($apiKey);
            $len = max($len, 6);
            $parts[] = substr($apiKey, 0, $l[] = rand(1, $len - 5));
            $parts[] = substr($apiKey, $l[0], $l[] = rand(1, $len - $l[0] - 3));
            $parts[] = substr($apiKey, array_sum($l));
            $apikeyPart1 = base64_encode($parts[0]);
            $apikeyPart2 = base64_encode($parts[1]);
            $apikeyPart3 = base64_encode($parts[2]);
        }

        return view('panel.user.openai.rewriter.index', compact(
            'apikeyPart1',
            'apikeyPart2',
            'apikeyPart3',
            'apiUrl',
        ));
    }

    public function getYoutubeCaptions(Request $request): JsonResponse|bool|array|string
    {
        $vidURL = $request->video_url;

        return (new youtubeTranscriptService)->getTranscript($vidURL);
    }

    private function getOpenAiApiKey(?User $user): string
    {
        return ApiHelper::setOpenAiKey();
    }

    private function getStableApiKey(): string
    {
        $stableDiffusionKeys = explode(',', $this->settings_two->stable_diffusion_api_key);

        return $stableDiffusionKeys[array_rand($stableDiffusionKeys)];
    }

    /**
     * Get the default model based on the AI engine.
     *
     * @throws Exception
     */
    private function getDefaultModel(?EngineEnum $engine): ?EntityEnum
    {
        return match ($engine) {
            EngineEnum::OPEN_AI          => $this->getDefaultOpenAiImageModel(),
            EngineEnum::STABLE_DIFFUSION => $this->getStableDiffusionDefaultModel(),
            EngineEnum::FAL_AI           => $this->getDefaultFalAiModel(),
            EngineEnum::PI_API           => EntityEnum::MIDJOURNEY,
            default                      => throw new Exception(__('Invalid AI Engine')),
        };
    }

    /**
     * Process image generation based on the AI engine.
     *
     * @throws Exception|GuzzleException
     */
    private function processImageGeneration(?EngineEnum $engine, ?EntityEnum $model, array $param): array
    {
        return match (true) {
            $engine === EngineEnum::FAL_AI && $model === EntityEnum::SEEDREAM_4       => $this->processFalAISeeDreamV4Image($model, $param),
            $engine === EngineEnum::FAL_AI && $model === EntityEnum::NANO_BANANA      => $this->processFalAINanoBananaImage($model, $param),
            $engine === EngineEnum::FAL_AI && in_array($model, [EntityEnum::NANO_BANANA_PRO, EntityEnum::NANO_BANANA_PRO_1K, EntityEnum::NANO_BANANA_PRO_2K, EntityEnum::NANO_BANANA_PRO_4K, EntityEnum::NANO_BANANA_2, EntityEnum::NANO_BANANA_2_1K, EntityEnum::NANO_BANANA_2_2K, EntityEnum::NANO_BANANA_2_4K], true) => $this->processFalAINanoBananaImage($model, $param),
            $engine === EngineEnum::FAL_AI && $model === EntityEnum::PYXAL          => $this->processZImage($param),
            $engine === EngineEnum::FAL_AI && in_array($model, [EntityEnum::GPT_IMAGE_15_I2I_MEDIUM, EntityEnum::GPT_IMAGE_15_I2I_HIGH], true) => $this->processGptImage15I2I($model, $param),
            $engine === EngineEnum::FAL_AI && in_array($model, [EntityEnum::GPT_IMAGE_15_T2I_MEDIUM, EntityEnum::GPT_IMAGE_15_T2I_HIGH], true) => $this->processGptImage15T2I($model, $param),
            $engine === EngineEnum::FAL_AI && in_array($model, [EntityEnum::IDEOGRAM_V3_T2I_TURBO, EntityEnum::IDEOGRAM_V3_T2I_BALANCED, EntityEnum::IDEOGRAM_V3_T2I_QUALITY], true) => $this->processIdeogramV3T2I($model, $param),
            $engine === EngineEnum::FAL_AI && in_array($model, [
                EntityEnum::IDEOGRAM_CHARACTER_TURBO_1, EntityEnum::IDEOGRAM_CHARACTER_TURBO_2, EntityEnum::IDEOGRAM_CHARACTER_TURBO_3, EntityEnum::IDEOGRAM_CHARACTER_TURBO_4,
                EntityEnum::IDEOGRAM_CHARACTER_BALANCED_1, EntityEnum::IDEOGRAM_CHARACTER_BALANCED_2, EntityEnum::IDEOGRAM_CHARACTER_BALANCED_3, EntityEnum::IDEOGRAM_CHARACTER_BALANCED_4,
                EntityEnum::IDEOGRAM_CHARACTER_QUALITY_1, EntityEnum::IDEOGRAM_CHARACTER_QUALITY_2, EntityEnum::IDEOGRAM_CHARACTER_QUALITY_3, EntityEnum::IDEOGRAM_CHARACTER_QUALITY_4,
            ], true) => $this->processIdeogramCharacter($model, $param),
            $engine === EngineEnum::FAL_AI && $model === EntityEnum::IMAGEN_4 => $this->processImagen4($model, $param),
            $engine === EngineEnum::FAL_AI && in_array($model, [
                EntityEnum::IMAGEN_4_FAST_1,
                EntityEnum::IMAGEN_4_FAST_2,
                EntityEnum::IMAGEN_4_FAST_3,
                EntityEnum::IMAGEN_4_FAST_4,
            ], true) => $this->processImagen4Fast($model, $param),
            $engine === EngineEnum::FAL_AI && $model === EntityEnum::MJ_API_FAST       => $this->processMjApiFast($model, $param),
            $engine === EngineEnum::OPEN_AI && in_array($model, [EntityEnum::GPT_IMAGE_1, EntityEnum::GPT_IMAGE_1_5], true) => $this->processOpenAIGptImage1($model, $param),
            $engine === EngineEnum::OPEN_AI                                           => $this->processOpenAIImage($model, $param),
            $engine === EngineEnum::STABLE_DIFFUSION                                  => $this->processStableDiffusionImage($model, $param),
            $engine === EngineEnum::FAL_AI                                            => $this->processFalAIImage($model, $param),
            $engine === EngineEnum::PI_API                                            => $this->processPiAPIImage($model, $param),
            default                                                                   => throw new Exception(__('Invalid AI Engine')),
        };
    }

    /**
     * @throws Exception
     */
    public function generateImageWithOpenAI(?string $prompt): ?string
    {
        $chkLmt = Helper::checkImageDailyLimit('generate_openai_image_output_lock');
        if ($chkLmt->getStatusCode() === 429) {
            return __('Daily image generation limit reached');
        }

        $model = $this->getDefaultModel(EngineEnum::OPEN_AI);
        $driver = Entity::driver($model)->inputImageCount(1)->calculateCredit();

        try {
            $driver->redirectIfNoCreditBalance();
        } catch (Exception $e) {
            return __('You have no credits left. Please consider upgrading your plan.');
        }

        $param = [
            'description' => $prompt,
            'size'        => $this->getDemoImageSize($model),
            'quality'     => 'standard',
        ];

        $imageDetails = $this->isGptImageModel($model)
            ? $this->processGptImageForChat($model, $param)
            : $this->processOpenAIImage($model, $param);
        Usage::getSingle()->updateImageCounts($driver->calculate());
        $driver->decreaseCredit();
        $savePath = $this->saveImageOutputToStorage($imageDetails);

        return '![Image](' . $savePath . ')';
    }

    public function generateImageWithFluxSchnell(?string $prompt): ?string
    {
        $chkLmt = Helper::checkImageDailyLimit('generate_openai_image_output_lock');
        if ($chkLmt->getStatusCode() === 429) {
            return __('Daily image generation limit reached');
        }

        $model = EntityEnum::FLUX_SCHNELL;
        $user = Auth::user();
        $driver = Entity::driver($model)->forUser($user)->inputImageCount(1);
        if (! $user) {
            return __('You have no credits left. Please consider upgrading your plan.');
        }

        $isUnlimitedImageCredit = false;
        $deductedImageCredits = 0;

        $creditResult = $this->checkAndDeductImageCredits($model, $user, 1);
        if ($creditResult['error'] !== null) {
            return $creditResult['error'];
        }
        $isUnlimitedImageCredit = (bool) ($creditResult['isUnlimited'] ?? false);
        $deductedImageCredits = (int) ($creditResult['deductedAmount'] ?? 0);
        $refundDeductedCredits = static function () use ($user, $isUnlimitedImageCredit, $deductedImageCredits): void {
            if (! $isUnlimitedImageCredit && $deductedImageCredits > 0) {
                $user->increment('image_credits', $deductedImageCredits);
            }
        };

        try {
            $imageDetails = $this->processFalAIImage($model, [
                'description'     => $prompt,
                'image_generator' => EntityEnum::FLUX_SCHNELL->value,
            ]);
        } catch (Exception $e) {
            $refundDeductedCredits();
            return $e->getMessage() ?: __('Image generation failed');
        }

        $requestId = (string) ($imageDetails['requestId'] ?? '');
        if ($requestId === '') {
            $refundDeductedCredits();
            return __('Image generation failed');
        }

        $maxWaitSeconds = 90;
        $pollIntervalSeconds = 2;
        $startedAt = time();
        $resolvedImage = null;

        while ((time() - $startedAt) < $maxWaitSeconds) {
            $check = FalAIService::check($requestId, $model);

            if ($check === null) {
                sleep($pollIntervalSeconds);
                continue;
            }

            if (is_array($check) && isset($check['error'])) {
                $refundDeductedCredits();
                return __('Image generation failed: ') . ($check['error'] ?? __('Unknown error'));
            }

            if (is_array($check) && isset($check['image']) && is_array($check['image'])) {
                $resolvedImage = $check['image'];
                break;
            }

            sleep($pollIntervalSeconds);
        }

        if (! $resolvedImage || ! isset($resolvedImage['url'])) {
            $refundDeductedCredits();
            return __('Image generation is taking longer than expected. Please try again.');
        }

        $imageUrl = (string) ($resolvedImage['url'] ?? '');
        $imagePayload = $this->resolveFalImagePayload($imageUrl, (string) ($resolvedImage['content_type'] ?? ''));
        if (! $imagePayload) {
            $refundDeductedCredits();
            return __('Image generated but failed to download output.');
        }

        $extension = mimeToExtension($imagePayload['mime'] ?: 'image/png') ?: 'png';
        $imageDetails = [
            'prompt'       => (string) $prompt,
            'imageContent' => $imagePayload['binary'],
            'nameOfImage'  => Str::random(12) . '-FLUX-SCHNELL-' . Str::slug(explode(' ', mb_substr((string) $prompt, 0, 15))[0]) . '.' . $extension,
        ];

        Usage::getSingle()->updateImageCounts($driver->calculate());

        $savePath = $this->saveImageOutputToStorage($imageDetails);

        return '![Image](' . $savePath . ')';
    }

    /**
     * True when the default OpenAI image model is gpt-image-1 or gpt-image-1.5.
     */
    private function isGptImageModel(?EntityEnum $model): bool
    {
        return $model === EntityEnum::GPT_IMAGE_1 || $model === EntityEnum::GPT_IMAGE_1_5;
    }

    /**
     * GPT Image generation for programmatic callers (e.g. chat) using $param, not request().
     */
    private function processGptImageForChat(?EntityEnum $model, array $param): array
    {
        $prompt = $param['description'];

        if (is_null($prompt)) {
            throw new RuntimeException(__('You must provide a prompt'));
        }

        $imageContent = app(CreateImageService::class)
            ->setModel($model?->value)
            ->setPrompt($prompt)
            ->generateForAi();

        if ($imageContent !== null) {
            $nameOfImage = Str::random(12) . '-GPT-IMG-' . Str::slug(explode(' ', mb_substr($prompt, 0, 15))[0]) . '.png';

            return [
                'prompt'       => $prompt,
                'imageContent' => base64_decode($imageContent),
                'nameOfImage'  => $nameOfImage,
            ];
        }

        throw new RuntimeException(__('Image generation failed'));
    }

    public function processOpenAIGptImage1(?EntityEnum $model, array $param)
    {
        $images = request('image_src');

        $prompt = request('description') ?: request('stable_description');

        if (is_null($prompt)) {
            throw new Exception(__('Invalid Image Prompt'));
        }

        $imageContent = null;

        if ($images && is_array($images) && count($images) > 0) {
            $imagePaths = [];

            foreach ($images as $image) {
                $imagePaths[] = 'uploads/' . $image->store('', ['disk' => 'uploads']);
            }

            $imageContent = app(CreateImageEditService::class)
                ->setImages($imagePaths)
                ->setModel($model?->value)
                ->setPrompt($prompt)
                ->generateForAi();
        } else {
            $imageContent = app(CreateImageService::class)
                ->setModel($model?->value)
                ->setPrompt($prompt)
                ->generateForAi();
        }

        if ($imageContent !== null) {
            $nameOfImage = Str::random(12) . '-GPT-IMG-' . Str::slug(explode(' ', mb_substr($prompt, 0, 15))[0]) . '.png';

            $contents = base64_decode($imageContent);

            return [
                'prompt'                => $prompt,
                'imageContent'          => $contents,
                'nameOfImage'           => $nameOfImage,
            ];
        }

        throw ValidationException::withMessages([
            'message' => trans('Image generation failed'),
        ]);
    }

    private function processOpenAIImage(?EntityEnum $model, array $param): array
    {
        $is_demo = Helper::appIsDemo();
        $size = $param['size'];
        $description = $param['description'];
        $style = $param['image_style'] ?? null;
        $lighting = $param['image_lighting'] ?? null;
        $mood = $param['image_mood'] ?? null;
        $quality = $param['quality'];
        $prompt = $description;
        if (is_null($prompt)) {
            throw new RuntimeException(__('You must provide a prompt'));
        }
        $attributes = [
            'style'    => $style ? "$style style" : null,
            'lighting' => $lighting ? "$lighting lighting" : null,
            'mood'     => $mood ? "$mood mood" : null,
        ];
        $prompt .= ' ' . implode(' ', array_filter($attributes));

        $data = [
            'model'           => $model,
            'prompt'          => $prompt,
            'size'            => $is_demo ? $this->getDemoImageSize($model) : $size,
            'response_format' => 'b64_json',
            'n'               => 1,
        ];

        if ($model !== EntityEnum::DALL_E_2) {
            $data['quality'] = $is_demo ? 'standard' : $quality;
            $data['size'] = '1024x1024';
        }

        $response = FacadesOpenAI::images()->create($data);

        $contents = base64_decode($response['data'][0]['b64_json']);
        $nameOfImage = Str::random(12) . '-DALL-E-' . Str::slug(explode(' ', mb_substr($prompt, 0, 15))[0]) . '.png';

        return [
            'prompt'                => $prompt,
            'imageContent'          => $contents,
            'nameOfImage'           => $nameOfImage,
        ];
    }

    /**
     * @throws GuzzleException
     * @throws RandomException
     * @throws JsonException
     */
    private function processStableDiffusionImage(?EntityEnum $model, array $param): array
    {
        set_time_limit(0);
        ini_set('memory_limit', '-1');
        ini_set('max_execution_time', 3600);

        $stable_type = $param['type'];
        $prompt = $param['stable_description'];
        if (is_null($prompt)) {
            throw new RuntimeException(__('You must provide a prompt'));
        }
        $negative_prompt = $param['negative_prompt'];
        $style_preset = $param['style_preset'];
        $sampler = $param['sampler'];
        $clip_guidance_preset = $param['clip_guidance_preset'];
        $image_resolution = $param['image_resolution'];
        $init_image = $param['image_src'] ?? null;
        $mood = $param['image_mood'] ?? null;
        $defaultSdModel = $this->getStableDiffusionDefaultModel()->value;
        $isV2BetaModels = EntityEnum::fromSlug($defaultSdModel)->isV2BetaSdEntity();

        $width = (int) explode('x', $image_resolution)[0] ?? 1024;
        $height = (int) explode('x', $image_resolution)[1] ?? 1024;

        if ($defaultSdModel === BedrockEngine::BEDROCK->value && $stable_type === 'text-to-image') {
            $response = $this->bedrockService->invokeStableDiffusion($prompt, random_int(1, 1000000), $width, $height);
            $nameOfImage = Str::random(12) . '-AWS-SD-' . Str::slug(explode(' ', mb_substr($prompt, 0, 15))[0]) . '.png';

            return [
                'prompt'                => $prompt,
                'imageContent'          => $response,
                'nameOfImage'           => $nameOfImage,
            ];
        }
        $stableDiffusionKey = $this->getStableApiKey();
        if (empty($stableDiffusionKey)) {
            throw new RuntimeException(__('You must provide a StableDiffusion API Key.'));
        }

        $sd3Payload = [];
        $baseUri = $isV2BetaModels && in_array($stable_type, ['text-to-image', 'image-to-image'], true)
            ? 'https://api.stability.ai/v2beta/stable-image/generate/'
            : 'https://api.stability.ai/v1/generation/';
        $contentType = ($stable_type === 'image-to-image') ? 'multipart/form-data' : 'application/json';
        $client = new Client([
            'base_uri' => $baseUri,
            'headers'  => [
                'Content-Type'  => $contentType,
                'Authorization' => 'Bearer ' . $stableDiffusionKey,
                'Accept'        => 'application/json',
            ],
        ]);
        $payload = [
            'cfg_scale'            => 7,
            'clip_guidance_preset' => $clip_guidance_preset ?? 'NONE',
            'samples'              => 1,
            'steps'                => 50,
        ];
        if ($sampler) {
            $payload['sampler'] = $sampler;
        }
        if ($style_preset) {
            $payload['style_preset'] = $style_preset;
        }
        $content_type = 'json';
        switch ($stable_type) {
            case 'multi-prompt':
                $stable_url = 'text-to-image';
                $payload['width'] = $width;
                $payload['height'] = $height;
                $arr = [];
                foreach ($prompt as $p) {
                    $arr[] = [
                        'text'   => $p . ($mood === null ? '' : (' ' . $mood . ' mood.')),
                        'weight' => 1,
                    ];
                }
                $prompt = $arr;
                $payload['text_prompts'] = $prompt;

                break;
            case 'image-to-image':
                $content_type = 'multipart';
                $stable_url = $stable_type;
                $payload['init_image'] = $imageContent = $init_image->get();
                $imageName = $init_image->guessExtension();
                $sd3Payload = [
                    [
                        'name'     => 'prompt',
                        'contents' => $prompt,
                    ],
                    [
                        'name'     => 'mode',
                        'contents' => 'image-to-image',
                    ],
                    [
                        'name'     => 'strength',
                        'contents' => 0.96,
                    ],
                    [
                        'name'     => 'cfg_scale',
                        'contents' => 7,
                    ],
                    [
                        'name'     => 'image',
                        'contents' => $imageContent,
                        'filename' => $imageName,
                    ],
                    [
                        'name'     => 'model',
                        'contents' => $defaultSdModel,
                    ],
                ];
                $prompt = [
                    [
                        'text'   => $prompt . ($mood === null ? '' : (' ' . $mood . ' mood.')),
                        'weight' => 1,
                    ],
                ];
                $payload['text_prompts'] = $prompt;

                break;
            default:
                $stable_url = $stable_type;
                $payload['width'] = $width;
                $payload['height'] = $height;
                $sd3Payload = [
                    [
                        'name'     => 'prompt',
                        'contents' => $prompt,
                    ],
                    [
                        'name'     => 'file',
                        'contents' => 'no',
                    ],
                    [
                        'name'     => 'output_format',
                        'contents' => 'png',
                    ],
                ];
                $prompt = [
                    [
                        'text'   => $prompt . ($mood === null ? '' : (' ' . $mood . ' mood.')),
                        'weight' => 1,
                    ],
                ];
                $payload['text_prompts'] = $prompt;

                break;
        }
        if ($negative_prompt) {
            $prompt[] = ['text' => $negative_prompt, 'weight' => -1];
        }
        if ($content_type === 'multipart') {
            $multipart = [];
            foreach ($payload as $key => $value) {
                if (! is_array($value)) {
                    $multipart[] = ['name' => $key, 'contents' => $value];

                    continue;
                }
                foreach ($value as $multiKey => $multiValue) {
                    $multiName = $key . '[' . $multiKey . ']' . (is_array($multiValue) ? '[' . key($multiValue) . ']' : '') . '';
                    $multipart[] = ['name' => $multiName, 'contents' => (is_array($multiValue) ? reset($multiValue) : $multiValue)];
                }
            }
            $payload = $multipart;
        }

        try {
            if ($isV2BetaModels && in_array($stable_type, ['text-to-image', 'image-to-image'], true)) {
                $defaultSdModel = 'sd3';
                if ($stable_type !== 'image-to-image') {
                    $sd3Payload[] = ['name' => 'model', 'contents' => $defaultSdModel];
                }
                $response = $client->post($defaultSdModel, [
                    'headers'   => ['accept' => 'application/json'],
                    'multipart' => $sd3Payload,
                ]);
            } elseif ($stable_type === 'upscale') {
                set_time_limit(500);
                $http = new Client([
                    'headers'  => [
                        'Content-Type'  => $contentType,
                        'Authorization' => 'Bearer ' . $stableDiffusionKey,
                        'Accept'        => 'application/json',
                    ],
                ]);
                $response = $http->post('https://api.stability.ai/v2beta/stable-image/upscale/fast', [
                    'multipart' => [
                        [
                            'name'     => 'image',
                            'contents' => $init_image->get(),
                            'filename' => $init_image->guessExtension(),
                        ],
                        [
                            'name'     => 'output_format',
                            'contents' => 'png',
                        ],
                    ],
                ]);
            } else {
                $defaultSdModel = $stable_type === 'multi-prompt' ? EntityEnum::STABLE_DIFFUSION_XL_1024_V_1_0->value : $defaultSdModel;
                $response = $client->post($defaultSdModel . '/' . $stable_url, [$content_type => $payload]);
            }
        } catch (Exception $e) {
            if ($e->hasResponse()) {
                try {
                    $responseBody = $e->getResponse()->getBody()->getContents();
                    $errorData = json_decode($responseBody, true);
                    $errorMessage = $errorData['message'] ?? ($errorData['errors'][0] ?? 'Unknown error');

                    throw new RuntimeException($errorMessage);
                } catch (JsonException $jsonException) {
                    throw new RuntimeException('Failed to decode error response.');
                }
            } else {
                throw new RuntimeException('An unexpected error occurred: ' . $e->getMessage());
            }
        }

        $body = $response->getBody();
        if ($response->getStatusCode() === 200) {
            $nameOfPrompt = explode(' ', mb_substr($prompt[0]['text'], 0, 15))[0];
            $nameOfImage = Str::random(12) . '-STABLE-' . $nameOfPrompt . '.png';
            if (
                ($stable_type === 'text-to-image' || $stable_type === 'image-to-image') && $isV2BetaModels
            ) {
                $contents = base64_decode(json_decode($body, false, 512, JSON_THROW_ON_ERROR)->image);
            }else if ($stable_type === 'upscale'){
                
                $contents = base64_decode(json_decode($body, false, 512, JSON_THROW_ON_ERROR)->image);
            }
            else {
                $contents = base64_decode(json_decode($body, false, 512, JSON_THROW_ON_ERROR)->artifacts[0]->base64);
            }
        } else {
            if ($body->status === 'error') {
                $message = $body->message;
            } else {
                $message = __('Failed, Try Again');
            }

            throw new RuntimeException($message);
        }

        return [
            'prompt'                => $prompt[0]['text'],
            'imageContent'          => $contents,
            'nameOfImage'           => $nameOfImage,
        ];
    }

    private function processPiAPIImage(?EntityEnum $model, array $param): array
    {
        // Check if this is Pyxal or Midjourney
        if (isset($param['image_generator']) && $param['image_generator'] === 'pyxal') {
            return $this->processZImage($param);
        }

        $prompt = $param['description_midjourney'];
        if (is_null($prompt)) {
            throw new RuntimeException(__('You must provide a prompt'));
        }

        $aspectRatio = $param['image_size'] ?? '1:1';
        $requestId = PiAPIService::generate($prompt, $aspectRatio);

        return [
            'engine'                => EngineEnum::PI_API,
            'requestId'             => $requestId,
            'status'                => 'IN_QUEUE',
            'output'                => asset(self::LOADING_GIF),
            'prompt'                => $prompt,
            'imageContent'          => $prompt,
            'nameOfImage'           => Str::random(12) . '-MIDJOURNEY-' . Str::slug(explode(' ', mb_substr($prompt, 0, 15))[0]) . '.png',
        ];
    }

    private function processZImage(array $param): array
    {
        $prompt = $param['description_z_image'] ?? $param['description'];
        if (is_null($prompt)) {
            throw new RuntimeException(__('You must provide a prompt'));
        }

        // Get aspect ratio from parameter (required by Kie AI Pyxal API)
        $aspectRatio = $param['z_image_aspect_ratio'] ?? '1:1';

        $requestId = \App\Extensions\ZImage\System\Services\ZImageService::generate(
            $prompt,
            $aspectRatio
        );

        return [
            'engine'                => EngineEnum::FAL_AI,
            'requestId'             => $requestId,
            'status'                => 'IN_QUEUE',
            'output'                => asset(self::LOADING_GIF),
            'prompt'                => $prompt,
            'imageContent'          => $prompt,
            'nameOfImage'           => Str::random(12) . '-PYXAL-' . Str::slug(explode(' ', mb_substr($prompt, 0, 15))[0]) . '.png',
        ];
    }

    private function processGptImage15I2I(EntityEnum $model, array $param): array
    {
        $prompt = $param['description_gpt_image_15'] ?? $param['description'];
        if (is_null($prompt) || trim((string) $prompt) === '') {
            throw new RuntimeException(__('You must provide a prompt'));
        }

        $aspectRatio = $param['gpt_image_15_aspect_ratio'] ?? $param['aspect_ratio'] ?? '1:1';

        // Resolve image_input to URLs (required for image-to-image)
        $imageInputs = [];
        if (isset($param['image_input'])) {
            $imageInputData = $param['image_input'];
            if (is_array($imageInputData)) {
                foreach ($imageInputData as $imageInput) {
                    if (is_string($imageInput)) {
                        $imageInputs[] = filter_var($imageInput, FILTER_VALIDATE_URL) ? $imageInput : url($imageInput);
                    } elseif ($imageInput instanceof UploadedFile) {
                        try {
                            $uploadedUrl = $this->uploadSingleFile(['image_input' => $imageInput], 'image_input', true);
                            if ($uploadedUrl) {
                                $imageInputs[] = $uploadedUrl;
                            }
                        } catch (Exception $e) {
                            Log::error('Failed to upload image_input for GPT Image 1.5', ['error' => $e->getMessage()]);
                        }
                    }
                }
            }
        }

        if (empty($imageInputs)) {
            throw new RuntimeException(__('At least one input image is required for GPT Image 1.5 image-to-image'));
        }

        $quality = $model === EntityEnum::GPT_IMAGE_15_I2I_HIGH ? 'high' : 'medium';

        $requestId = KieAIImageService::generateGptImage15I2I(
            trim((string) $prompt),
            $quality,
            $aspectRatio,
            $imageInputs
        );

        $slug = $quality === 'high' ? 'HIGH' : 'MED';
        return [
            'engine'                => EngineEnum::FAL_AI,
            'requestId'             => $requestId,
            'status'                => 'IN_QUEUE',
            'output'                => asset(self::LOADING_GIF),
            'prompt'                => $prompt,
            'imageContent'          => $prompt,
            'nameOfImage'           => Str::random(12) . '-GPTIMAGE15-' . $slug . '-' . Str::slug(explode(' ', mb_substr((string) $prompt, 0, 15))[0]) . '.png',
        ];
    }

    private function processGptImage15T2I(EntityEnum $model, array $param): array
    {
        $prompt = $param['description_gpt_image_15_t2i'] ?? $param['description'];
        if (is_null($prompt) || trim((string) $prompt) === '') {
            throw new RuntimeException(__('You must provide a prompt'));
        }

        $aspectRatio = $param['gpt_image_15_t2i_aspect_ratio'] ?? $param['aspect_ratio'] ?? '1:1';
        $quality = $model === EntityEnum::GPT_IMAGE_15_T2I_HIGH ? 'high' : 'medium';

        $requestId = KieAIImageService::generateGptImage15T2I(
            trim((string) $prompt),
            $quality,
            $aspectRatio
        );

        $slug = $quality === 'high' ? 'HIGH' : 'MED';
        return [
            'engine'                => EngineEnum::FAL_AI,
            'requestId'             => $requestId,
            'status'                => 'IN_QUEUE',
            'output'                => asset(self::LOADING_GIF),
            'prompt'                => $prompt,
            'imageContent'          => $prompt,
            'nameOfImage'           => Str::random(12) . '-GPTIMAGE15-T2I-' . $slug . '-' . Str::slug(explode(' ', mb_substr((string) $prompt, 0, 15))[0]) . '.png',
        ];
    }

    private function processIdeogramV3T2I(EntityEnum $model, array $param): array
    {
        $prompt = $param['description_ideogram_v3'] ?? $param['description'];
        if (is_null($prompt) || trim((string) $prompt) === '') {
            throw new RuntimeException(__('You must provide a prompt'));
        }

        $renderingSpeed = match ($model) {
            EntityEnum::IDEOGRAM_V3_T2I_TURBO => 'TURBO',
            EntityEnum::IDEOGRAM_V3_T2I_QUALITY => 'QUALITY',
            default => 'BALANCED',
        };

        $imageSize = $param['ideogram_v3_image_size'] ?? 'square';
        $options = ['image_size' => $imageSize];

        if (isset($param['ideogram_v3_style']) && $param['ideogram_v3_style'] !== '') {
            $options['style'] = $param['ideogram_v3_style'];
        }
        if (isset($param['ideogram_v3_expand_prompt'])) {
            $options['expand_prompt'] = filter_var($param['ideogram_v3_expand_prompt'], FILTER_VALIDATE_BOOLEAN);
        }
        if (!empty($param['ideogram_v3_negative_prompt'])) {
            $options['negative_prompt'] = $param['ideogram_v3_negative_prompt'];
        }
        if (isset($param['ideogram_v3_seed']) && $param['ideogram_v3_seed'] !== '' && $param['ideogram_v3_seed'] !== null) {
            $options['seed'] = (int) $param['ideogram_v3_seed'];
        }

        $requestId = KieAIImageService::generateIdeogramV3T2I(
            trim((string) $prompt),
            $renderingSpeed,
            $options
        );

        $slug = $renderingSpeed;
        return [
            'engine'                => EngineEnum::FAL_AI,
            'requestId'             => $requestId,
            'status'                => 'IN_QUEUE',
            'output'                => asset(self::LOADING_GIF),
            'prompt'                => $prompt,
            'imageContent'          => $prompt,
            'nameOfImage'           => Str::random(12) . '-IDEOGRAM-V3-' . $slug . '-' . Str::slug(explode(' ', mb_substr((string) $prompt, 0, 15))[0]) . '.png',
        ];
    }

    private function processIdeogramCharacter(EntityEnum $model, array $param): array
    {
        $prompt = $param['description_ideogram_character'] ?? $param['description'];
        if (is_null($prompt) || trim((string) $prompt) === '') {
            throw new RuntimeException(__('You must provide a prompt for Ideogram Character'));
        }

        $referenceUrls = $this->resolveIdeogramCharacterReferenceUrls($param);
        if (empty($referenceUrls)) {
            throw new RuntimeException(__('At least one reference image is required for Ideogram Character'));
        }

        $slug = $model->value;
        $parts = explode('/', $slug);
        $renderingSpeed = strtoupper($parts[2] ?? 'BALANCED');
        $numImages = (int) ($parts[3] ?? 1);
        if (!in_array($numImages, [1, 2, 3, 4], true)) {
            $numImages = 1;
        }

        $options = [];
        if (isset($param['ideogram_character_style']) && $param['ideogram_character_style'] !== '') {
            $options['style'] = $param['ideogram_character_style'];
        }
        if (isset($param['ideogram_character_expand_prompt'])) {
            $options['expand_prompt'] = filter_var($param['ideogram_character_expand_prompt'], FILTER_VALIDATE_BOOLEAN);
        }
        if (isset($param['ideogram_character_image_size']) && $param['ideogram_character_image_size'] !== '') {
            $options['image_size'] = $param['ideogram_character_image_size'];
        }
        if (isset($param['ideogram_character_seed']) && $param['ideogram_character_seed'] !== '' && $param['ideogram_character_seed'] !== null) {
            $options['seed'] = (int) $param['ideogram_character_seed'];
        }
        if (!empty($param['ideogram_character_negative_prompt'])) {
            $options['negative_prompt'] = $param['ideogram_character_negative_prompt'];
        }

        $requestId = KieAIImageService::generateIdeogramCharacter(
            trim((string) $prompt),
            $referenceUrls,
            $renderingSpeed,
            $numImages,
            $options
        );

        return [
            'engine'                => EngineEnum::FAL_AI,
            'requestId'             => $requestId,
            'status'                => 'IN_QUEUE',
            'output'                => asset(self::LOADING_GIF),
            'prompt'                => $prompt,
            'imageContent'          => $prompt,
            'nameOfImage'           => Str::random(12) . '-IDEOGRAM-CHARACTER-' . $renderingSpeed . '-' . Str::slug(explode(' ', mb_substr((string) $prompt, 0, 15))[0]) . '.png',
        ];
    }

    private function processImagen4Fast(EntityEnum $model, array $param): array
    {
        $prompt = $param['description_imagen4_fast'] ?? $param['description'];
        if (is_null($prompt) || trim((string) $prompt) === '') {
            throw new RuntimeException(__('You must provide a prompt'));
        }

        $aspectRatio = $param['imagen4_fast_aspect_ratio'] ?? $param['aspect_ratio'] ?? '1:1';

        // Number of images: from param (like Ideogram Character) then fall back to model slug
        $slug = $model->value;
        $parts = explode('/', $slug);
        $numImages = (int) ($param['imagen4_fast_num_images'] ?? $param['image_number_of_images'] ?? $parts[2] ?? 1);
        if ($numImages < 1 || $numImages > 4) {
            $numImages = 1;
        }

        $options = [
            'aspect_ratio'    => $aspectRatio,
            'num_images'      => $numImages,
        ];

        if (!empty($param['imagen4_fast_negative_prompt'])) {
            $options['negative_prompt'] = $param['imagen4_fast_negative_prompt'];
        }

        if (isset($param['imagen4_fast_seed']) && $param['imagen4_fast_seed'] !== '' && $param['imagen4_fast_seed'] !== null) {
            $options['seed'] = (int) $param['imagen4_fast_seed'];
        }

        $requestId = KieAIImageService::generateImagen4Fast(
            trim((string) $prompt),
            $options
        );

        return [
            'engine'                => EngineEnum::FAL_AI,
            'requestId'             => $requestId,
            'status'                => 'IN_QUEUE',
            'output'                => asset(self::LOADING_GIF),
            'prompt'                => $prompt,
            'imageContent'          => $prompt,
            'nameOfImage'           => Str::random(12) . '-IMAGEN4-FAST-' . $numImages . '-' . Str::slug(explode(' ', mb_substr((string) $prompt, 0, 15))[0]) . '.png',
        ];
    }

    private function processImagen4(EntityEnum $model, array $param): array
    {
        $prompt = $param['description_imagen4'] ?? $param['description'];
        if (is_null($prompt) || trim((string) $prompt) === '') {
            throw new RuntimeException(__('You must provide a prompt'));
        }

        $aspectRatio = $param['imagen4_aspect_ratio'] ?? $param['aspect_ratio'] ?? '1:1';

        $options = [
            'aspect_ratio' => $aspectRatio,
        ];

        if (!empty($param['imagen4_negative_prompt'])) {
            $options['negative_prompt'] = $param['imagen4_negative_prompt'];
        }

        if (isset($param['imagen4_seed']) && $param['imagen4_seed'] !== '' && $param['imagen4_seed'] !== null) {
            $options['seed'] = (int) $param['imagen4_seed'];
        }

        $requestId = KieAIImageService::generateImagen4(
            trim((string) $prompt),
            $options
        );

        return [
            'engine'                => EngineEnum::FAL_AI,
            'requestId'             => $requestId,
            'status'                => 'IN_QUEUE',
            'output'                => asset(self::LOADING_GIF),
            'prompt'                => $prompt,
            'imageContent'          => $prompt,
            'nameOfImage'           => Str::random(12) . '-IMAGEN4-' . Str::slug(explode(' ', mb_substr((string) $prompt, 0, 15))[0]) . '.png',
        ];
    }

    /**
     * Resolve reference_image_urls from request (up to 5): URLs or uploaded files.
     *
     * @return array<int, string> List of image URLs
     */
    private function resolveIdeogramCharacterReferenceUrls(array $param): array
    {
        $urls = [];
        $key = 'ideogram_character_reference_images';
        $value = $param[$key] ?? null;

        if (is_array($value)) {
            foreach (array_slice($value, 0, 5) as $item) {
                if (is_string($item)) {
                    $url = filter_var($item, FILTER_VALIDATE_URL) ? $item : url($item);
                    $urls[] = $url;
                } elseif ($item instanceof UploadedFile) {
                    try {
                        $url = $this->uploadSingleFile([$key => $item], $key, true);
                        if ($url) {
                            $urls[] = $url;
                        }
                    } catch (Exception $e) {
                        Log::error('Failed to upload Ideogram Character reference image', ['error' => $e->getMessage()]);
                    }
                }
            }
        }

        $keys = ['ideogram_character_reference_image_1', 'ideogram_character_reference_image_2', 'ideogram_character_reference_image_3', 'ideogram_character_reference_image_4', 'ideogram_character_reference_image_5'];
        foreach ($keys as $k) {
            $v = $param[$k] ?? null;
            if (is_string($v) && $v !== '') {
                $urls[] = filter_var($v, FILTER_VALIDATE_URL) ? $v : url($v);
            } elseif ($v instanceof UploadedFile) {
                try {
                    $url = $this->uploadSingleFile([$k => $v], $k, true);
                    if ($url) {
                        $urls[] = $url;
                    }
                } catch (Exception $e) {
                    Log::error('Failed to upload Ideogram Character reference image', ['error' => $e->getMessage()]);
                }
            }
        }

        return array_slice(array_values(array_unique($urls)), 0, 5);
    }

    private function processFalAINanoBananaImage(?EntityEnum $model, array $param): array
    {
        // Get prompt - check model-specific keys first
        if (in_array($model, [
            EntityEnum::NANO_BANANA_PRO,
            EntityEnum::NANO_BANANA_PRO_1K,
            EntityEnum::NANO_BANANA_PRO_2K,
            EntityEnum::NANO_BANANA_PRO_4K,
            EntityEnum::NANO_BANANA_2,
            EntityEnum::NANO_BANANA_2_1K,
            EntityEnum::NANO_BANANA_2_2K,
            EntityEnum::NANO_BANANA_2_4K,
        ], true)) {
            $prompt = $param['description_nano_banana_pro'] ?? $param['description_nano_banana'] ?? $param['description'];
        } else {
            $prompt = $param['description_nano_banana'] ?? $param['description'];
        }

        if (is_null($prompt)) {
            throw new RuntimeException(__('You must provide a prompt'));
        }

        // Build parameters for KieAI service
        $serviceParams = [];
        
        if ($model === EntityEnum::NANO_BANANA) {
            // nano-banana parameters
            if (isset($param['output_format'])) {
                $serviceParams['output_format'] = $param['output_format'];
            }
            if (isset($param['image_size'])) {
                $serviceParams['image_size'] = $param['image_size'];
            }
            
            $requestId = KieAIImageService::generateNanoBanana($prompt, $serviceParams);
        } elseif (in_array($model, [EntityEnum::NANO_BANANA_PRO, EntityEnum::NANO_BANANA_PRO_1K, EntityEnum::NANO_BANANA_PRO_2K, EntityEnum::NANO_BANANA_PRO_4K], true)) {
            // nano-banana-pro parameters
            if (isset($param['aspect_ratio'])) {
                $serviceParams['aspect_ratio'] = $param['aspect_ratio'];
            }
            if (isset($param['resolution'])) {
                $serviceParams['resolution'] = $param['resolution'];
            }
            if (isset($param['output_format'])) {
                $serviceParams['output_format'] = $param['output_format'];
            }
            
            // Handle image_input - can be URLs (from JS upload) or UploadedFile objects
            $imageInputs = [];
            
            // First, check if image_input is in the param array (from JS upload as URLs)
            if (isset($param['image_input'])) {
                $imageInputData = $param['image_input'];
                
                // Handle array case (from FormData with image_input[])
                if (is_array($imageInputData)) {
                    foreach ($imageInputData as $imageInput) {
                        if (is_string($imageInput)) {
                            // It's a URL string
                            if (filter_var($imageInput, FILTER_VALIDATE_URL)) {
                                // Already a full URL, use directly
                                $imageInputs[] = $imageInput;
                            } elseif (str_starts_with($imageInput, '/')) {
                                // Relative URL, convert to absolute
                                $imageInputs[] = url($imageInput);
                            } else {
                                // Try to make it a full URL
                                $imageInputs[] = url($imageInput);
                            }
                        } elseif ($imageInput instanceof UploadedFile) {
                            // It's an uploaded file, upload to R2 and get URL
                            try {
                                $uploadedUrl = $this->uploadSingleFile(['image_input' => $imageInput], 'image_input', true);
                                if ($uploadedUrl) {
                                    $imageInputs[] = $uploadedUrl;
                                }
                            } catch (Exception $e) {
                                Log::error('Failed to upload image_input file', [
                                    'error' => $e->getMessage(),
                                ]);
                            }
                        }
                    }
                } 
            }
            
      
            
            // Add image_input to service params if we have any (optional for image-to-image)
            if (!empty($imageInputs)) {
                $serviceParams['image_input'] = $imageInputs;
            }
           
            $requestId = KieAIImageService::generateNanoBananaPro($prompt, $serviceParams);
        } elseif (in_array($model, [EntityEnum::NANO_BANANA_2, EntityEnum::NANO_BANANA_2_1K, EntityEnum::NANO_BANANA_2_2K, EntityEnum::NANO_BANANA_2_4K], true)) {
            // nano-banana-2 parameters
            if (isset($param['aspect_ratio'])) {
                $serviceParams['aspect_ratio'] = $param['aspect_ratio'];
            }
            if (isset($param['resolution'])) {
                $serviceParams['resolution'] = $param['resolution'];
            }
            if (isset($param['output_format'])) {
                $serviceParams['output_format'] = $param['output_format'];
            }
            if (isset($param['google_search'])) {
                $serviceParams['google_search'] = $param['google_search'];
            }

            // Handle image_input - can be URLs (from JS upload) or UploadedFile objects
            $imageInputs = [];

            // First, check if image_input is in the param array (from JS upload as URLs)
            if (isset($param['image_input'])) {
                $imageInputData = $param['image_input'];

                // Handle array case (from FormData with image_input[])
                if (is_array($imageInputData)) {
                    foreach ($imageInputData as $imageInput) {
                        if (is_string($imageInput)) {
                            // It's a URL string
                            if (filter_var($imageInput, FILTER_VALIDATE_URL)) {
                                // Already a full URL, use directly
                                $imageInputs[] = $imageInput;
                            } elseif (str_starts_with($imageInput, '/')) {
                                // Relative URL, convert to absolute
                                $imageInputs[] = url($imageInput);
                            } else {
                                // Try to make it a full URL
                                $imageInputs[] = url($imageInput);
                            }
                        } elseif ($imageInput instanceof UploadedFile) {
                            // It's an uploaded file, upload to R2 and get URL
                            try {
                                $uploadedUrl = $this->uploadSingleFile(['image_input' => $imageInput], 'image_input', true);
                                if ($uploadedUrl) {
                                    $imageInputs[] = $uploadedUrl;
                                }
                            } catch (Exception $e) {
                                Log::error('Failed to upload image_input file', [
                                    'error' => $e->getMessage(),
                                ]);
                            }
                        }
                    }
                } 
            }

            // Add image_input to service params if we have any (optional for image-to-image)
            if (!empty($imageInputs)) {
                $serviceParams['image_input'] = $imageInputs;
            }

            $requestId = KieAIImageService::generateNanoBanana2($prompt, $serviceParams);
        } else {
            throw new RuntimeException(__('Invalid model for Nano Banana image generation'));
        }

        return [
            'engine'                => EngineEnum::FAL_AI,
            'requestId'             => $requestId,
            'status'                => 'IN_QUEUE',
            'output'                => asset(self::LOADING_GIF),
            'prompt'                => $prompt,
            'imageContent'          => null,
            'model'                 => $model->value,
            'nameOfImage'           => Str::random(12) . '-NANO-BANANA-' . Str::slug(explode(' ', mb_substr($prompt, 0, 15))[0]) . '.png',
        ];
    }

    private function processFalAISeeDreamV4Image(?EntityEnum $model, array $param): array
    {
        $prompt = $param['description_seedream_v4'] ?? $param['description'];

        if (is_null($prompt)) {
            throw new RuntimeException(__('You must provide a prompt'));
        }

        $requestId = FalAIService::generate($prompt, $model);

        return [
            'engine'                => EngineEnum::FAL_AI,
            'requestId'             => $requestId,
            'status'                => 'IN_QUEUE',
            'output'                => asset(self::LOADING_GIF),
            'prompt'                => $prompt,
            'imageContent'          => null,
            'model'                 => $model->value,
            'nameOfImage'           => Str::random(12) . '-FLUX-' . Str::slug(explode(' ', mb_substr($prompt, 0, 15))[0]) . '.png',
        ];
    }

    private function processFalAIImage(?EntityEnum $model, array $param): array
    {
        if (in_array($param['image_generator'] ?? null, ['ideogram', 'ideogram-v2'], true)) {
            $prompt = $param['description_ideogram'] ?? null;
        } else {
            $prompt = $param['description_flux_pro'] ?? ($param['description'] ?? null);
        }

        if (is_null($prompt)) {
            throw new RuntimeException(__('You must provide a prompt'));
        }
        if (FalAIService::isGrokModel($model)) {
            return $this->processGrokSyncImage($model, $prompt);
        }

        if ($model === EntityEnum::IDEOGRAM) {
            $requestId = FalAIService::ideogramGenerate($prompt);
        } elseif ($model === EntityEnum::FLUX_PRO_KONTEXT || $model === EntityEnum::FLUX_PRO_KONTEXT_MAX_MULTI) {
            $requestId = FalAIService::generateKontext($prompt, $model, request('image_src'));
        } else {
            $requestId = FalAIService::generate($prompt, $model);
        }

        return [
            'engine'                => EngineEnum::FAL_AI,
            'requestId'             => $requestId,
            'status'                => 'IN_QUEUE',
            'output'                => asset(self::LOADING_GIF),
            'prompt'                => $prompt,
            'imageContent'          => null,
            'model'                 => $model->value,
            'nameOfImage'           => Str::random(12) . '-FLUX-' . Str::slug(explode(' ', mb_substr($prompt, 0, 15))[0]) . '.png',
        ];
    }

    private function processGrokSyncImage(EntityEnum $model, string $prompt): array
    {
        $result = FalAIService::generateGrokSync($prompt, $model);
        $imageUrl = (string) data_get($result, 'images.0.url', '');

        if ($imageUrl === '') {
            throw new RuntimeException(__('Image generation failed.'));
        }

        $imagePayload = $this->resolveFalImagePayload(
            $imageUrl,
            (string) data_get($result, 'images.0.content_type', '')
        );

        if (! $imagePayload) {
            throw new RuntimeException(__('Failed to download generated image.'));
        }

        $extension = mimeToExtension($imagePayload['mime'] ?: 'image/png');
        if (! $extension) {
            $extension = pathinfo((string) parse_url($imageUrl, PHP_URL_PATH), PATHINFO_EXTENSION) ?: 'png';
        }

        return [
            'engine'       => EngineEnum::FAL_AI,
            'requestId'    => null,
            'status'       => 'COMPLETED',
            'prompt'       => $prompt,
            'imageContent' => $imagePayload['binary'],
            'model'        => $model->value,
            'nameOfImage'  => Str::random(12) . '-GROK-' . Str::slug(explode(' ', mb_substr($prompt, 0, 15))[0]) . '.' . $extension,
        ];
    }

    private function resolveFalImagePayload(string $imageUrl, string $fallbackMimeType = ''): ?array
    {
        if (str_starts_with($imageUrl, 'data:image')) {
            if (! preg_match('/^data:(image\/[a-zA-Z0-9.+-]+);base64,(.+)$/', $imageUrl, $matches)) {
                return null;
            }

            $binary = base64_decode(str_replace(' ', '+', $matches[2]), true);
            if ($binary === false) {
                return null;
            }

            return [
                'binary' => $binary,
                'mime'   => $matches[1],
            ];
        }

        $response = Http::timeout(120)->get($imageUrl);
        if (! $response->successful()) {
            return null;
        }

        $mimeType = $response->header('Content-Type');
        if (is_string($mimeType)) {
            $mimeType = trim(strtok($mimeType, ';'));
        } else {
            $mimeType = '';
        }

        return [
            'binary' => $response->body(),
            'mime'   => $mimeType ?: $fallbackMimeType,
        ];
    }

    private function saveEntryToDatabase(array $imageDetails, User $user, OpenAIGenerator $post, string $code, string $savePath, ?EntityEnum $model, int $modelCreditCost = 0, bool $isUnlimitedModel = false): UserOpenai
    {
        $payload = request()?->all();
        $payload['model'] = $model?->value;

        $data = [
            'team_id'   => $user->team_id,
            'title'     => $imageDetails['prompt'] ? Str::limit($imageDetails['prompt'], 40) : $imageDetails['nameOfImage'],
            'slug'      => Str::random(7) . Str::slug($user?->fullName()) . '-workbook',
            'user_id'   => $user->id,
            'openai_id' => $post->id,
            'input'     => $imageDetails['prompt'],
            'response'  => $code,
            'output'    => ThumbImage(url($savePath)),
            'hash'      => Str::random(256),
            'credits'   => 1,
            'words'     => 0,
            'storage'   => $this->settings_two->ai_image_storage,
            'payload'   => $payload,
            'engine'	   => isset($imageDetails['engine']) ? $imageDetails['engine']?->value : null,
            'model_credit_cost' => max(0, $modelCreditCost),
            'is_unlimited_model' => $isUnlimitedModel,
        ];
        $isAsyncFalOrPiOutput = isset($imageDetails['engine'])
            && ($imageDetails['engine'] === EngineEnum::FAL_AI || $imageDetails['engine'] === EngineEnum::PI_API)
            && (empty($imageDetails['imageContent']) || (($imageDetails['status'] ?? '') === 'IN_QUEUE'));

        if ($isAsyncFalOrPiOutput) {
            if (array_key_exists('requestId', $imageDetails)) {
                $data['request_id'] = $imageDetails['requestId'];
            }
            if (isset($imageDetails['status'])) {
                $data['status'] = $imageDetails['status'];
            }
            if (isset($imageDetails['output'])) {
                $data['output'] = $imageDetails['output'];
            }
        }
        // Explicitly ensure nano-banana models have IN_QUEUE status when request is sent
        if (in_array($model?->value ?? '', ['nano-banana', 'nano-banana-pro', 'google/nano-banana'], true)) {
            $data['status'] = 'IN_QUEUE';
            if (isset($imageDetails['requestId'])) {
                $data['request_id'] = $imageDetails['requestId'];
            }
        }

        return UserOpenai::create($data);
    }

    /**
     * Check and deduct user image_credits when model is not unlimited.
     *
     * @param  int  $numberOfImages  Number of images to generate (cost = costPerImage * numberOfImages)
     * @return array{isUnlimited: bool, deductedAmount: int, error: string|null}
     */
    private function checkAndDeductImageCredits(EntityEnum $entityEnum, User $user, int $numberOfImages = 1): array
    {
        try {
            $driver = Entity::driver($entityEnum)->forUser($user);

            if ($driver->isUnlimitedCredit()) {
                return [
                    'isUnlimited'    => true,
                    'deductedAmount' => 0,
                    'error'         => null,
                ];
            }

            $creditData = $driver->getCredit();
            $costPerImage = (int) ($creditData['credit'] ?? 0);
            $totalCost = $costPerImage * max(1, $numberOfImages);

            if ($user->image_credits < $totalCost) {
                return [
                    'isUnlimited'    => false,
                    'deductedAmount' => 0,
                    'error'         => __('You do not have enough image credits. You have :current credits but need :required credits.', [
                        'current'  => $user->image_credits,
                        'required' => $totalCost,
                    ]),
                ];
            }

            $user->decrement('image_credits', $totalCost);

            return [
                'isUnlimited'    => false,
                'deductedAmount' => $totalCost,
                'error'         => null,
            ];
        } catch (Exception $e) {
            Log::error('Image credits check failed', [
                'error'    => $e->getMessage(),
                'entity'   => $entityEnum->value,
                'user_id'  => $user->id,
            ]);

            return [
                'isUnlimited'    => false,
                'deductedAmount' => 0,
                'error'          => __('Failed to check image credits: ') . $e->getMessage(),
            ];
        }
    }

    private function saveImageOutputToStorage(array $imageDetails): string
    {
        $deferStorage = isset($imageDetails['engine'])
            && ($imageDetails['engine'] === EngineEnum::FAL_AI || $imageDetails['engine'] === EngineEnum::PI_API)
            && (empty($imageDetails['imageContent']) || (($imageDetails['status'] ?? '') === 'IN_QUEUE'));

        if ($deferStorage) {
            return '/';
        }

        $image_storage = $this->settings_two->ai_image_storage;

        return match ($image_storage) {
            self::STORAGE_S3    => $this->saveImageToS3($imageDetails),
            self::CLOUDFLARE_R2 => $this->saveImageToR2($imageDetails),
            default             => $this->saveImageToLocal($imageDetails),
        };
    }

    private function saveImageToS3(array $imageDetails): string
    {
        $localPath = $this->saveImageToLocal($imageDetails);

        try {
            $uploadedFile = new File($localPath);
            $aws_path = Storage::disk('s3')->put('', $uploadedFile);
            $fullAWSPath = Storage::disk('s3')->url($aws_path);
        } catch (Exception $e) {
            throw new RuntimeException('AWS Error - ' . $e->getMessage());
        }

        return $fullAWSPath;
    }

    private function saveImageToLocal(array $imageDetails): string
    {
        Storage::disk('public')->put($imageDetails['nameOfImage'], $imageDetails['imageContent']);

        return 'uploads/' . $imageDetails['nameOfImage'];
    }

    private function saveImageToR2(array $imageDetails): string
    {
        Storage::disk('r2')->put($imageDetails['nameOfImage'], $imageDetails['imageContent']);

        return Storage::disk('r2')->url($imageDetails['nameOfImage']);
    }

    private function processMjApiFast(EntityEnum $model, array $param): array
    {
        $prompt = $param['description_midjourney'] ?? $param['description'] ?? null;

        if ($prompt === null) {
            throw new RuntimeException(__('You must provide a prompt'));
        }

        $serviceParams = [];

        if (isset($param['aspect_ratio'])) {
            $serviceParams['aspect_ratio'] = $param['aspect_ratio'];
        }

        if (isset($param['version'])) {
            $serviceParams['version'] = $param['version'];
        }

        if (isset($param['stylization'])) {
            $serviceParams['stylization'] = $param['stylization'];
        }

        if (isset($param['weirdness'])) {
            $serviceParams['weirdness'] = $param['weirdness'];
        }

        if (isset($param['variety'])) {
            $serviceParams['variety'] = $param['variety'];
        }

        if (isset($param['watermark'])) {
            $serviceParams['watermark'] = $param['watermark'];
        }

        if (isset($param['enable_translation'])) {
            $serviceParams['enable_translation'] = $param['enable_translation'] === '1' || $param['enable_translation'] === 1 || $param['enable_translation'] === true;
        }

        if (isset($param['fileUrl'])) {
            $serviceParams['fileUrl'] = $param['fileUrl'];
        }

        if (isset($param['fileUrls']) && is_array($param['fileUrls'])) {
            $serviceParams['fileUrls'] = $param['fileUrls'];
        }

        $requestId = KieAIImageService::generateMjApiFast($prompt, $serviceParams);

        return [
            'engine'        => EngineEnum::FAL_AI,
            'requestId'     => $requestId,
            'status'        => 'IN_QUEUE',
            'output'        => asset(self::LOADING_GIF),
            'output_url'    => null,
            'prompt'        => $prompt,
            'image_storage' => $param['image_storage'] ?? setting('image_storage', 'public'),
            'imageContent'  => $prompt,
            'nameOfImage'   => Str::random(12) . '-MJ-API-FAST-' . Str::slug(explode(' ', mb_substr((string) $prompt, 0, 15))[0]) . '.png',
            'payload'       => [
                'model'       => $model->value,
                'aspectRatio' => $serviceParams['aspect_ratio'] ?? null,
                'version'     => $serviceParams['version'] ?? null,
            ],
        ];
    }

    private function getEngineCode(?EngineEnum $engine, ?string $imageGenerator = null): string
    {
        // Special handling for Pyxal which uses PI_API engine
        if ($engine === EngineEnum::PI_API && $imageGenerator === 'pyxal') {
            return 'ZI';
        }

        if (in_array($imageGenerator, ['gpt-image-1.5/medium', 'gpt-image-1.5/high', 'gpt-image-1.5-text-to-image/medium', 'gpt-image-1.5-text-to-image/high'], true)) {
            return 'GI';
        }
        if (in_array($imageGenerator, ['ideogram/v3-text-to-image/TURBO', 'ideogram/v3-text-to-image/BALANCED', 'ideogram/v3-text-to-image/QUALITY'], true)) {
            return 'IV3';
        }
        if (str_starts_with((string) $imageGenerator, 'ideogram/character/')) {
            return 'ICHAR';
        }
        if (str_starts_with((string) $imageGenerator, 'google/imagen4-fast/')) {
            return 'IM4F';
        }

        return match ($engine) {
            EngineEnum::STABLE_DIFFUSION => 'SD',
            EngineEnum::FAL_AI           => 'FL',
            EngineEnum::PI_API           => 'PI',
            default                      => 'DE',
        };
    }

    private function getDemoImageSize(?EntityEnum $model): string
    {
        return match ($model) {
            EntityEnum::DALL_E_3 => '1024x1024',
            EntityEnum::DALL_E_2 => '256x256',
            default              => '512x512',
        };
    }

    private function getDefaultOpenAiImageModel(): EntityEnum
    {
        $default = match ($this->settings_two->dalle) {
            'dalle3' => EntityEnum::DALL_E_3->slug(),
            'dalle2' => EntityEnum::DALL_E_2->slug(),
            default  => $this->settings_two->dalle,
        };

        return EntityEnum::fromSlug($default) ?? EntityEnum::DALL_E_2;
    }

    private function getStableDiffusionDefaultModel(): EntityEnum
    {
        return EntityEnum::fromSlug($this->settings_two?->stablediffusion_default_model) ?? EntityEnum::SD_3;
    }

    private function getDefaultFalAiModel(): EntityEnum
    {
        return EntityEnum::fromSlug(setting('fal_ai_default_model', EntityEnum::FLUX_PRO->value)) ?? EntityEnum::FLUX_PRO;
    }

    private function applyPromptRules(string $prompt): string
    {
        $prompt .= '
        here some rules you must follow:
            1. Dont use double quotation ".." marks in answers.
        ';

        return $prompt;
    }

    /**
     * Truncate string to fit MySQL TEXT column (65,535 bytes) to avoid "Data too long" error.
     */
    private function truncateForTextColumn(string $value): string
    {
        $maxBytes = 65500; // leave small margin below 65535

        if (strlen($value) <= $maxBytes) {
            return $value;
        }

        return mb_strcut($value, 0, $maxBytes, 'UTF-8');
    }

    /**
     * Upload a single file and return the file name or URL
     *
     * @param array $validated Validated request data containing the file
     * @param string $fieldName Name of the field containing the file
     * @param bool $returnUrl Whether to return the full URL or just the file name
     * @return string|null File name or URL, or null if file not found
     * @throws RuntimeException
     */
    private function uploadSingleFile(array $validated, string $fieldName, bool $returnUrl = false): ?string
    {
        if (! isset($validated[$fieldName]) || ! ($validated[$fieldName] instanceof UploadedFile)) {
            Log::warning('File upload skipped - field not found or not an UploadedFile', [
                'field' => $fieldName,
                'exists' => isset($validated[$fieldName]),
                'type' => isset($validated[$fieldName]) ? gettype($validated[$fieldName]) : 'not set',
            ]);
            return null;
        }

        $file = $validated[$fieldName];
        $fileName = null;

        try {
            $fileName = $this->generateUniqueFileName($file);
            $content = file_get_contents($file->getRealPath());

            $disk = Storage::disk(self::UPLOAD_DISK);
            $putResult = $disk->put($fileName, $content);

            if (! $putResult) {
                throw new RuntimeException(__('File upload failed: Storage put operation failed'));
            }

            if ($returnUrl) {
                // Use Storage URL method for R2 disk to get the correct public URL
                $url = $disk->url($fileName);
                return $url;
            }

            return $fileName;
        } catch (Exception $e) {
            Log::error('File upload failed', [
                'field' => $fieldName,
                'fileName' => $fileName ?? 'unknown',
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);

            throw new RuntimeException(__('File upload failed: ') . $e->getMessage());
        }
    }

    /**
     * Generate a unique file name for an uploaded file
     *
     * @param UploadedFile $file The uploaded file
     * @return string Unique file name with extension
     */
    private function generateUniqueFileName(UploadedFile $file): string
    {
        return Str::random(self::RANDOM_STRING_LENGTH) . '.' . $file->guessExtension();
    }
}
