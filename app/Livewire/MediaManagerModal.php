<?php

namespace App\Livewire;

use App\Extensions\AiChatProImageChat\System\Models\AiChatProImageModel;
use App\Extensions\AIImagePro\System\Models\AiImageProModel;
use App\Extensions\AiVideoPro\System\Models\UserFall;
use App\Enums\AiImageStatusEnum;
use App\Helpers\Classes\Helper;
use App\Helpers\Classes\MarketplaceHelper;
use App\Models\ExportedVideo;
use App\Models\UserOpenai;
use Carbon\Carbon;
use Exception;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Livewire\Attributes\On;
use Livewire\Component;
use Livewire\WithFileUploads;

class MediaManagerModal extends Component
{
    use WithFileUploads;

    private const DEFAULT_ALLOWED_TYPES = 'jpg,jpeg,png,gif,webp,svg,bmp,tif,tiff,ico,avif,heic,heif,mp4,mov,avi,mkv,webm,wmv,m4v,3gp,mpeg,mpg,mp3,wav,m4a,aac,ogg,flac,opus,pdf,txt,csv,rtf,md,doc,docx,xls,xlsx,ppt,pptx,odt,ods,odp,json,xml,zip,rar,7z,tar,gz';

    public string $activeFilter = 'Images';

    public bool $isProcessingFiles = false;

    public string $processingMessage = '';

    public bool $showModal = false;

    public string $searchTerm = '';

    public array $allowedTypes = ['all']; // 'image', 'video', 'file', or 'all'

    /** @var int[] */
    public array $selectedOtherFiles = [];

    public int $loadedOtherFilesCount = 0;

    public bool $hasMoreOtherFiles = true;

    /** @var int[] */
    public array $selectedImages = [];

    public array $selectedStockImages = [];

    public array $selectedStockVideos = [];

    /** @var int[] */
    public array $selectedVideos = [];

    public $uploadingFiles = [];

    /** @var string[] */
    public array $filters = [];

    public array $sortButtons = [];

    public string $sort = 'created_at';

    public string $sortAscDesc = 'desc';

    // Infinite scroll properties
    public int $loadedImagesCount = 0;

    public int $loadedVideosCount = 0;

    public int $loadPerBatch = 12;

    public bool $hasMoreImages = true;

    public bool $hasMoreVideos = true;

    public int $currentPage = 1;

    public int $totalImagesCount = 0;

    public int $totalVideosCount = 0;

    public int $totalOtherFilesCount = 0;

    public int $totalStockImagesCount = 0;

    public int $totalStockVideosCount = 0;

    public bool $isLoading = false;

    // Upload properties
    public bool $isUploading = false;

    public string $uploadProgress = '';

    public array $uploadErrors = [];

    public array $uploadedFiles = [];

    public bool $allowMultipleSelection = false;

    protected $listeners = [
        'loadMore' => 'loadMore',
    ];

    /**
     * @return array<int, string>
     */
    private function getConfiguredAllowedTypes(): array
    {
        return collect(explode(',', (string) setting('media_allowed_types', self::DEFAULT_ALLOWED_TYPES)))
            ->map(static fn ($type) => strtolower(trim($type)))
            ->filter(static fn ($type) => $type !== '')
            ->unique()
            ->values()
            ->toArray();
    }

    protected function rules()
    {
        $maxSize = (int) setting('media_max_size', 25) * 1024; // Convert MB to KB for Laravel validation

        return [
            'uploadingFiles.*' => "file|max:{$maxSize}",
        ];
    }

    protected function messages()
    {
        $maxSize = setting('media_max_size', 25);

        return [
            'uploadingFiles.*.max'  => __("Each file must be smaller than {$maxSize}MB."),
            'uploadingFiles.*.file' => __('The uploaded item must be a valid file.'),
        ];
    }

    public function mount(): void
    {
        $this->filters = array_filter([
            'Upload Files',
            'Images',
            'Videos',
            'Other Files',
            empty(setting('pexels_api_key')) ? null : 'Stock Images',
            empty(setting('pexels_api_key')) ? null : 'Stock Videos',
            MarketplaceHelper::isRegistered('google-drive') ? 'Google Drive' : null,
        ]);

        $this->sortButtons = [
            ['label' => __('Date'), 'sort' => 'created_at'],
            ['label' => __('Title'), 'sort' => 'title'],
            ['label' => __('Input'), 'sort' => 'input'],
        ];
    }

    public function updatedSearchTerm(): void
    {
        // Reset counters when search term changes
        $this->resetLoadingCounters();
        // Load initial batch immediately after search
        $this->loadInitialBatch();
        // Emit event to reinitialize intersection observer
        $this->dispatch('searchUpdated');
    }

    public function updatedActiveFilter(): void
    {
        // Reset counters when filter changes
        $this->resetLoadingCounters();
        // Load initial batch for new filter
        $this->loadInitialBatch();
        // Emit event to reinitialize intersection observer
        $this->dispatch('searchUpdated');
    }

    public function updatedSort(): void
    {
        // Reset counters when sort changes
        $this->resetLoadingCounters();
        // Reload data with new sort
        $this->loadInitialBatch();
    }

    public function updatedSortAscDesc(): void
    {
        // Reset counters when sort direction changes
        $this->resetLoadingCounters();
        // Reload data with new sort direction
        $this->loadInitialBatch();
    }

    public function updatedUploadingFiles(): void
    {
        $isAdmin = auth()->user()?->isAdmin() ?? false;
        $maxFiles = $isAdmin ? PHP_INT_MAX : (int) setting('media_max_files', 5);
        $maxSizeMB = $isAdmin ? PHP_INT_MAX : (int) setting('media_max_size', 25);
        $allowedTypes = $isAdmin ? [] : $this->getConfiguredAllowedTypes();

        if (! $isAdmin) {
            if (! in_array('txt', $allowedTypes, true)) {
                $allowedTypes[] = 'txt';
            }
        }

        // Set processing state immediately
        $this->isProcessingFiles = true;
        $this->processingMessage = $isAdmin ? __('Admin mode: Processing files...') : __('Validating selected files...');
        $this->uploadErrors = [];

        // Emit event to update UI immediately
        $this->dispatch('fileProcessingStarted');

        if (empty($this->uploadingFiles)) {
            $this->isProcessingFiles = false;
            $this->processingMessage = '';

            return;
        }

        try {
            // Update processing message for large file validation
            if (count($this->uploadingFiles) > 1) {
                $this->processingMessage = $isAdmin
                    ? __('Admin mode: Processing ' . count($this->uploadingFiles) . ' files...')
                    : __('Validating ' . count($this->uploadingFiles) . ' files...');
            }

            // Validate file count using dynamic setting (skip for admin)
            if (! $isAdmin && count($this->uploadingFiles) > $maxFiles) {
                $this->uploadErrors[] = __("Maximum {$maxFiles} files allowed per upload.");
                $this->uploadingFiles = array_slice($this->uploadingFiles, 0, $maxFiles);
            }

            $validFiles = [];
            $processedCount = 0;

            // Validate each file with progress updates (skip validation for admin)
            foreach ($this->uploadingFiles as $index => $file) {
                $processedCount++;

                if (! $file) {
                    continue;
                }

                // Update progress for multiple files
                if (count($this->uploadingFiles) > 1) {
                    $this->processingMessage = $isAdmin
                        ? __("Admin mode: Processing file {$processedCount} of " . count($this->uploadingFiles) . '...')
                        : __("Validating file {$processedCount} of " . count($this->uploadingFiles) . '...');
                }

                $fileName = $file->getClientOriginalName();
                $fileSize = $file->getSize();

                // Skip all validation for admin users
                if ($isAdmin) {
                    $validFiles[] = $file;

                    continue;
                }

                // Check file size using dynamic setting (only for non-admin)
                $maxSizeBytes = $maxSizeMB * 1024 * 1024;
                if ($fileSize > $maxSizeBytes) {
                    $this->uploadErrors[] = __("File '{$fileName}' is larger than {$maxSizeMB}MB.");

                    continue;
                }

                // Check file type using dynamic setting (only for non-admin)
                $extension = $this->resolvedUploadExtension($file);
                if (! in_array($extension, $allowedTypes)) {
                    $this->uploadErrors[] = __("File '{$fileName}' has an unsupported format. Allowed types: " . implode(', ', $allowedTypes));

                    continue;
                }

                // Additional validation for very large files (show progress)
                if ($fileSize > 10 * 1024 * 1024) { // Files larger than 10MB
                    $this->processingMessage = __("Processing large file: {$fileName}...");
                    // Add a small delay to allow UI to update for very large files
                    usleep(100000); // 0.1 second
                }

                $validFiles[] = $file;
            }

            // Update the files array with only valid files
            $this->uploadingFiles = $validFiles;

            // Final processing message
            if (count($validFiles) > 0) {
                $this->processingMessage = $isAdmin
                    ? __('Admin mode: Files ready for upload!')
                    : __('Files ready for upload!');
            }

        } catch (Exception $e) {
            $this->uploadErrors[] = 'Error processing files: ' . $e->getMessage();
        } finally {
            // Clear processing state
            $this->isProcessingFiles = false;
            $this->processingMessage = '';

            // Emit completion event
            $this->dispatch('fileProcessingCompleted', [
                'validFileCount' => count($this->uploadingFiles),
                'hasErrors'      => ! empty($this->uploadErrors),
            ]);

            // Automatically start upload if there are valid files
            if (! empty($this->uploadingFiles)) {
                $this->uploadFiles(); // Trigger upload automatically
            }
        }
    }

    public function clearProcessingState(): void
    {
        $this->isProcessingFiles = false;
        $this->processingMessage = '';
    }

    public function uploadFiles(): void
    {
        $this->validateOnly('uploadingFiles');

        if (empty($this->uploadingFiles)) {
            $this->uploadErrors[] = __('No files selected for upload.');

            return;
        }

        $this->isUploading = true;
        $this->uploadProgress = __('Starting upload...');
        $this->uploadedFiles = [];
        $this->uploadErrors = [];

        try {
            foreach ($this->uploadingFiles as $index => $file) {
                if (! $file) {
                    continue;
                }

                $this->uploadProgress = __('Uploading file ' . ($index + 1) . ' of ' . count($this->uploadingFiles) . '...');

                if (! isFileSecure($file)) {
                    $this->uploadErrors[] = __("File '{$file->getClientOriginalName()}' is not allowed for security reasons.");

                    continue;
                }

                $clientExt = strtolower(pathinfo($file->getClientOriginalName(), PATHINFO_EXTENSION));
                $extension = $this->resolvedUploadExtension($file);
                $isImage = in_array($extension, ['jpg', 'jpeg', 'png', 'gif', 'webp', 'svg']);
                $isVideo = in_array($extension, ['mp4', 'avi', 'mov', 'wmv', 'flv', 'webm']);
                $fileType = match (true) {
                    $isImage => 'images',
                    $isVideo => 'videos',
                    default  => 'other',
                };

                // Create user-specific folder
                $userFolder = 'media/' . $fileType . '/u-' . auth()->id() . '/';

                // Ensure directory exists
                if (! Storage::disk('public')->exists($userFolder)) {
                    Storage::disk('public')->makeDirectory($userFolder);
                }

                // Generate unique filename to prevent conflicts
                $originalName = pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME);
                $sanitizedName = Str::slug($originalName);
                $uniqueName = $sanitizedName . '_' . time() . '_' . Str::random(5) . '.' . $extension;

                // Store the file
                $filePath = $file->storeAs($userFolder, $uniqueName, 'public');

                if ($filePath) {

                    $fullPath = Storage::disk('public')->path($filePath);
                    if (! validateUploadedFile($fullPath, $extension, $clientExt)) {
                        Storage::disk('public')->delete($filePath);
                        $this->uploadErrors[] = __("File '{$file->getClientOriginalName()}' failed security validation.");

                        continue;
                    }

                    $this->uploadedFiles[] = [
                        'name' => $file->getClientOriginalName(),
                        'path' => $filePath,
                        'type' => $fileType,
                        'size' => $file->getSize(),
                    ];
                } else {
                    $this->uploadErrors[] = __("Failed to upload '{$file->getClientOriginalName()}'.");
                }
            }

            $this->uploadProgress = __('Upload completed!');

            // Clear the upload files after successful upload
            $this->uploadingFiles = [];

            // Show success message
            if (count($this->uploadedFiles) > 0) {
                $this->dispatch('uploadComplete', [
                    'message' => count($this->uploadedFiles) . ' file(s) uploaded successfully!',
                    'files'   => $this->uploadedFiles,
                ]);

                // FIXED: Switch to appropriate tab based on the first uploaded file type
                if (count($this->uploadedFiles) > 0) {
                    $firstFileType = $this->uploadedFiles[0]['type'];

                    // Switch to the correct tab based on file type
                    switch ($firstFileType) {
                        case 'images':
                            $this->activeFilter = 'Images';

                            break;
                        case 'videos':
                            $this->activeFilter = 'Videos';

                            break;
                        case 'other':
                            $this->activeFilter = 'Other Files';

                            break;
                        default:
                            // Stay on Upload Files tab if type is unknown
                            break;
                    }

                    $this->resetLoadingCounters();
                    $this->loadInitialBatch();
                }
            }

        } catch (Exception $e) {
            $this->uploadErrors[] = 'Upload failed: ' . $e->getMessage();
        } finally {
            $this->isUploading = false;

            $this->dispatch('clearUploadProgress');
        }
    }

    /**
     * Symfony guessExtension() often mismatches the user's filename (e.g. .txt → bin, js, log).
     */
    private function resolvedUploadExtension($file): string
    {
        $clientExt = strtolower(pathinfo($file->getClientOriginalName(), PATHINFO_EXTENSION));
        if ($clientExt !== '') {
            return $clientExt;
        }
        $guessed = strtolower((string) $file->guessExtension());

        return $guessed;
    }

    private function resetLoadingCounters(): void
    {
        $this->currentPage = 1;
        $this->loadedImagesCount = 0;
        $this->loadedVideosCount = 0;
        $this->loadedOtherFilesCount = 0;
        $this->totalImagesCount = 0;
        $this->totalVideosCount = 0;
        $this->totalOtherFilesCount = 0;
        $this->totalStockImagesCount = 0;
        $this->totalStockVideosCount = 0;
        $this->hasMoreImages = true;
        $this->hasMoreVideos = true;
        $this->hasMoreOtherFiles = true;
    }

    private function loadInitialBatch(): void
    {
        $this->currentPage = 1;

        if ($this->activeFilter === 'Images') {
            $this->loadedImagesCount = $this->loadPerBatch;
        } elseif ($this->activeFilter === 'Videos') {
            $this->loadedVideosCount = max(6, (int) floor($this->loadPerBatch / 2));
        } elseif ($this->activeFilter === 'Other Files') {
            $this->loadedOtherFilesCount = $this->loadPerBatch;
        }
    }

    public function loadMore(): void
    {
        if ($this->isLoading || ! in_array($this->activeFilter, ['Images', 'Videos', 'Other Files'], true)) {
            return;
        }

        $this->goToPage($this->currentPage + 1);
    }

    public function goToPage(int $page): void
    {
        if ($this->isLoading) {
            return;
        }

        $this->currentPage = max(1, $page);
    }

    #[On('openMediaManager')]
    public function openModal($allowedTypes = ['all'], $isMultiple = false): void
    {
        if (! is_array($allowedTypes)) {
            $allowedTypes = ['all'];
        }

        $this->allowedTypes = $allowedTypes;
        $this->showModal = true;
        $this->allowMultipleSelection = filter_var($isMultiple, FILTER_VALIDATE_BOOLEAN);
        $this->loadInitialBatch();
    }

    public function closeModal(): void
    {
        $this->showModal = false;
        $this->dispatch('mediaManagerClosed');
        $this->clearFiles();
        $this->uploadErrors = [];
        $this->uploadProgress = '';
        $this->uploadedFiles = [];
        $this->isProcessingFiles = false;
        $this->processingMessage = '';
        $this->selectedImages = [];
        $this->selectedVideos = [];
        $this->selectedOtherFiles = [];
        $this->selectedStockImages = [];
        $this->selectedStockVideos = [];
    }

    // Updated getStockVideos method with better video file selection
    protected function getStockVideos(bool $getAllForSelection = false): Collection
    {
        $searchTerm = trim($this->searchTerm);
        if (empty($searchTerm)) {
            $this->totalStockVideosCount = 0;

            return collect();
        }

        $perPage = $this->getPerPageForFilter('Stock Videos');
        $page = max(1, $this->currentPage);

        try {
            $response = Http::withHeaders([
                'Authorization' => setting('pexels_api_key'),
            ])->get('https://api.pexels.com/videos/search', [
                'query'    => $searchTerm,
                'per_page' => $perPage,
                'page'     => $page,
            ]);

            if ($response->successful()) {
                $data = $response->json();
                $this->totalStockVideosCount = (int) ($data['total_results'] ?? 0);

                return collect($data['videos'] ?? [])->map(function ($video) {
                    // Get video files and sort by quality preference
                    $videoFiles = collect($video['video_files'] ?? []);

                    // First try to get a smaller/compressed version for preview
                    $previewFile = $videoFiles->first(function ($file) {
                        return in_array($file['quality'], ['sd', 'hd']) &&
                            isset($file['width']) && $file['width'] <= 640;
                    });

                    // If no small preview found, get the smallest available
                    if (! $previewFile) {
                        $previewFile = $videoFiles->sortBy('width')->first();
                    }

                    // For download, prefer HD quality
                    $downloadFile = $videoFiles->first(function ($file) {
                        return $file['quality'] === 'hd';
                    }) ?? $videoFiles->first(function ($file) {
                        return $file['quality'] === 'sd';
                    }) ?? $videoFiles->first();

                    return (object) [
                        'id'          => 'pexels_video_' . $video['id'],
                        'title'       => $video['tags'] ? ucfirst($video['tags']) : "Video by {$video['user']['name']}",
                        'url'         => $downloadFile['link'] ?? '', // Main video URL for download
                        'preview_url' => $previewFile['link'] ?? '', // Smaller preview URL for in-browser playback
                        'thumbnail'   => $video['image'] ?? '',
                        'duration'    => $video['duration'] ?? 0,
                        'source'      => 'pexels_video',
                        'created_at'  => now(),
                        'format_date' => now()->format('M d, Y'),
                        'width'       => $downloadFile['width'] ?? 0,
                        'height'      => $downloadFile['height'] ?? 0,
                        'file_type'   => $downloadFile['file_type'] ?? 'video/mp4',
                        'quality'     => $downloadFile['quality'] ?? 'sd',
                        // Additional debug info
                        'preview_width'  => $previewFile['width'] ?? 0,
                        'preview_height' => $previewFile['height'] ?? 0,
                    ];
                });
            }
        } catch (Exception $e) {
            Log::error('Pexels Video API Error: ' . $e->getMessage());
        }

        $this->totalStockVideosCount = 0;

        return collect();
    }

    public function downloadAndInsertStockVideos(): void
    {
        if (empty($this->selectedStockVideos)) {
            return;
        }

        $downloadedVideos = collect();
        $errors = [];

        foreach ($this->selectedStockVideos as $selectedId) {
            try {
                // Extract the actual video ID from the prefixed ID
                $videoId = str_replace('pexels_video_', '', (string) $selectedId);
                if ($videoId === '') {
                    continue;
                }

                $stockVideo = $this->getStockVideoById($videoId);
                if (! $stockVideo || empty($stockVideo->url)) {
                    $errors[] = 'Failed to load video details for ID: ' . $videoId;

                    continue;
                }

                // Download the video
                $response = Http::timeout(60)->get($stockVideo->url); // Increased timeout for videos

                if ($response->successful()) {
                    // Generate filename
                    $fileName = 'stock_video_' . $videoId . '_' . time() . '.mp4';
                    $userFolder = 'media/videos/u-' . auth()->id() . '/';

                    // Ensure directory exists
                    if (! Storage::disk('public')->exists($userFolder)) {
                        Storage::disk('public')->makeDirectory($userFolder);
                    }

                    $filePath = $userFolder . $fileName;
                    Storage::disk('public')->put($filePath, $response->body());

                    $absolutePath = Storage::disk('public')->path($filePath);
                    $durationSeconds = getVideoDurationSeconds($absolutePath);
                    if (($durationSeconds === null || $durationSeconds <= 0) && isset($stockVideo->duration) && (float) $stockVideo->duration > 0) {
                        $durationSeconds = (float) $stockVideo->duration;
                    }

                    // Create downloaded video object with consistent structure
                    $downloadedVideo = (object) [
                        'id'         => 'downloaded_video_' . $videoId . '_' . time(),
                        'title'      => $stockVideo->title,
                        'input'      => $stockVideo->title,
                        'output_url' => url('/uploads/' . $filePath),
                        'url'        => url('/uploads/' . $filePath),
                        'created_at' => now(),
                        'extension'  => 'mp4',
                        'type'       => 'video',
                        'source'     => 'stock_video_downloaded',
                        'file_path'  => $filePath,
                        'duration'   => $durationSeconds,
                    ];

                    $downloadedVideos->push($downloadedVideo);
                } else {
                    $errors[] = 'Failed to download: ' . $stockVideo->title;
                }
            } catch (Exception $e) {
                Log::error('Stock video download failed: ' . $e->getMessage());
                $errors[] = 'Download error for: ' . $stockVideo->title;
            }
        }

        // Show errors if any
        if (! empty($errors)) {
            foreach ($errors as $error) {
                $this->dispatch('stockVideoDownloadFailed', [
                    'message' => $error,
                ]);
            }
        }

        // If we have successfully downloaded videos, insert them
        if ($downloadedVideos->isNotEmpty()) {
            // Format the downloaded videos for frontend consumption
            $formattedItems = $downloadedVideos->map(function ($item) {
                return $this->formatMediaItemForSelection($item, 'video');
            });

            // Dispatch success message
            $this->dispatch('stockVideosDownloaded', [
                'message' => count($downloadedVideos) . ' stock video(s) downloaded and inserted successfully!',
                'files'   => $formattedItems->toArray(),
            ]);

            // Dispatch media selected event with downloaded videos
            $this->dispatch('mediaSelected', [
                'type'  => 'video',
                'items' => $formattedItems->toArray(),
            ]);

            // Reset selections and close modal
            $this->selectedStockVideos = [];
            $this->closeModal();

            // Switch to Videos tab to show the downloaded videos
            $this->activeFilter = 'Videos';
            $this->resetLoadingCounters();
            $this->loadInitialBatch();
        }
    }

    public function toggleSelect(string $type, string $id): void
    {
        $selectedProperty = match ($type) {
            'image'      => 'selectedImages',
            'video'      => 'selectedVideos',
            'other'      => 'selectedOtherFiles',
            'stockImage' => 'selectedStockImages',
            'stockVideo' => 'selectedStockVideos',
            default      => 'selectedImages'
        };

        $id = (string) $id;
        $index = array_search($id, $this->$selectedProperty, true);
        if ($index !== false) {
            unset($this->{$selectedProperty}[$index]);
            $this->{$selectedProperty} = array_values($this->{$selectedProperty});
        } else {
            $this->{$selectedProperty}[] = $id;
        }
    }

    public function changeFilter(string $filter): void
    {
        if ($this->isLoading) {
            return;
        }

        $this->isLoading = true;

        try {
            $this->activeFilter = $filter;
            $this->selectedImages = [];
            $this->selectedVideos = [];
            $this->selectedOtherFiles = [];
            $this->selectedStockImages = [];
            $this->selectedStockVideos = [];

            // Clear upload data when switching away from upload tab
            if ($filter !== 'Upload Files') {
                $this->clearFiles();
                $this->uploadErrors = [];
                $this->uploadProgress = '';
            }

            // Reset loading counters
            $this->resetLoadingCounters();

            // Load initial batch for the new filter
            $this->loadInitialBatch();

            // Emit event to update UI
            $this->dispatch('filterChanged', ['filter' => $filter]);
        } finally {
            $this->isLoading = false;
        }
    }

    /**
     * Download and insert selected stock images
     */
    public function downloadAndInsertStockImages(): void
    {
        if (empty($this->selectedStockImages)) {
            return;
        }

        $downloadedImages = collect();
        $errors = [];

        foreach ($this->selectedStockImages as $selectedId) {
            try {
                // Extract the actual image ID from the prefixed ID
                $imageId = str_replace('pexels_', '', (string) $selectedId);
                if ($imageId === '') {
                    continue;
                }

                $stockImage = $this->getStockImageById($imageId);
                if (! $stockImage || empty($stockImage->url)) {
                    $errors[] = 'Failed to load image details for ID: ' . $imageId;

                    continue;
                }

                // Download the image
                $response = Http::timeout(30)->get($stockImage->url);

                if ($response->successful()) {
                    // Generate filename
                    $fileName = 'stock_' . $imageId . '_' . time() . '.jpg';
                    $userFolder = 'media/images/u-' . auth()->id() . '/';

                    // Ensure directory exists
                    if (! Storage::disk('public')->exists($userFolder)) {
                        Storage::disk('public')->makeDirectory($userFolder);
                    }

                    $filePath = $userFolder . $fileName;
                    Storage::disk('public')->put($filePath, $response->body());

                    // Create downloaded image object with consistent structure
                    $downloadedImage = (object) [
                        'id'         => 'downloaded_' . $imageId . '_' . time(),
                        'title'      => $stockImage->title,
                        'input'      => $stockImage->title,
                        'output_url' => url('/uploads/' . $filePath),
                        'url'        => url('/uploads/' . $filePath),
                        'created_at' => now(),
                        'extension'  => 'jpg',
                        'type'       => 'image',
                        'source'     => 'stock_downloaded',
                        'file_path'  => $filePath,
                    ];

                    $downloadedImages->push($downloadedImage);
                } else {
                    $errors[] = 'Failed to download: ' . $stockImage->title;
                }
            } catch (Exception $e) {
                Log::error('Stock image download failed: ' . $e->getMessage());
                $errors[] = 'Download error for: ' . $stockImage->title;
            }
        }

        // Show errors if any
        if (! empty($errors)) {
            foreach ($errors as $error) {
                $this->dispatch('stockImageDownloadFailed', [
                    'message' => $error,
                ]);
            }
        }

        // If we have successfully downloaded images, insert them
        if ($downloadedImages->isNotEmpty()) {
            // Format the downloaded images for frontend consumption
            $formattedItems = $downloadedImages->map(function ($item) {
                return $this->formatMediaItemForSelection($item, 'image');
            });

            // Dispatch success message
            $this->dispatch('stockImagesDownloaded', [
                'message' => count($downloadedImages) . ' stock image(s) downloaded and inserted successfully!',
                'files'   => $formattedItems->toArray(),
            ]);

            // Dispatch media selected event with downloaded images
            $this->dispatch('mediaSelected', [
                'type'  => 'image',
                'items' => $formattedItems->toArray(),
            ]);

            // Reset selections and close modal
            $this->selectedStockImages = [];
            $this->closeModal();

            // Switch to Images tab to show the downloaded images
            $this->activeFilter = 'Images';
            $this->resetLoadingCounters();
            $this->loadInitialBatch();
        }
    }

    protected function getStockImageById(string $id): ?object
    {
        if ($id === '') {
            return null;
        }

        try {
            $response = Http::withHeaders([
                'Authorization' => setting('pexels_api_key'),
            ])->get("https://api.pexels.com/v1/photos/{$id}");

            if (! $response->successful()) {
                return null;
            }

            $photo = $response->json();
            if (! is_array($photo) || empty($photo['id'])) {
                return null;
            }

            return (object) [
                'id'        => 'pexels_' . $photo['id'],
                'title'     => $photo['alt'] ?: "Photo by {$photo['photographer']}",
                'url'       => $photo['src']['original'] ?? '',
                'thumbnail' => $photo['src']['medium'] ?? '',
                'source'    => 'pexels',
            ];
        } catch (Exception $e) {
            Log::error('Pexels Image details API Error: ' . $e->getMessage());

            return null;
        }
    }

    protected function getStockVideoById(string $id): ?object
    {
        if ($id === '') {
            return null;
        }

        try {
            $response = Http::withHeaders([
                'Authorization' => setting('pexels_api_key'),
            ])->get("https://api.pexels.com/videos/videos/{$id}");

            if (! $response->successful()) {
                return null;
            }

            $video = $response->json();
            if (! is_array($video) || empty($video['id'])) {
                return null;
            }

            $videoFiles = collect($video['video_files'] ?? []);
            $downloadFile = $videoFiles->first(function ($file) {
                return ($file['quality'] ?? null) === 'hd';
            }) ?? $videoFiles->first(function ($file) {
                return ($file['quality'] ?? null) === 'sd';
            }) ?? $videoFiles->first();

            return (object) [
                'id'       => 'pexels_video_' . $video['id'],
                'title'    => ! empty($video['tags']) ? ucfirst((string) $video['tags']) : "Video by {$video['user']['name']}",
                'url'      => $downloadFile['link'] ?? '',
                'duration' => (float) ($video['duration'] ?? 0),
            ];
        } catch (Exception $e) {
            Log::error('Pexels Video details API Error: ' . $e->getMessage());

            return null;
        }
    }

    public function changeSort(string $sort): void
    {
        if ($this->sort === $sort) {
            $this->sortAscDesc = $this->sortAscDesc === 'asc' ? 'desc' : 'asc';
        } else {
            $this->sort = $sort;
            $this->sortAscDesc = 'desc';
        }
    }

    protected function getUserUploadedOtherFiles(): Collection
    {
        if (! auth()->check()) {
            return collect();
        }

        $userUploadedMediaFolder = 'media/other/u-' . auth()->id() . '/';
        $disk = Storage::disk('public');

        if (! $disk->exists($userUploadedMediaFolder)) {
            return collect();
        }

        $files = $disk->files($userUploadedMediaFolder);

        return collect($files)
            ->map(function ($file) use ($disk) {
                $filename = basename($file);
                $extension = strtolower(pathinfo($file, PATHINFO_EXTENSION));

                try {
                    $lastModified = $disk->lastModified($file);
                    $createdAt = Carbon::createFromTimestamp($lastModified);
                } catch (Exception $e) {
                    $createdAt = Carbon::now();
                }

                $fileUrl = url('/uploads/' . $file);

                return (object) [
                    'id'          => 'file_' . md5($file),
                    'title'       => pathinfo($filename, PATHINFO_FILENAME),
                    'filename'    => $filename,
                    'extension'   => $extension,
                    'input'       => '',
                    'output_url'  => $fileUrl,
                    'url'         => $fileUrl,
                    'created_at'  => $createdAt,
                    'format_date' => $createdAt->format('M d, Y'),
                    'source'      => 'uploaded',
                    'file_path'   => $file,
                    'file_size'   => $disk->size($file),
                ];
            })
            ->values();
    }

    /**
     * Fetch other files with limit and offset for infinite scroll
     */
    protected function getOtherFiles(bool $getAllForSelection = false): Collection
    {
        // Get uploaded other files
        $uploadedOtherFiles = $this->getUserUploadedOtherFiles();

        // Filter by search term if provided
        $searchTerm = trim($this->searchTerm);
        $searchTermLower = strtolower($searchTerm);
        if (! empty($searchTerm)) {
            $uploadedOtherFiles = $uploadedOtherFiles->filter(function ($item) use ($searchTermLower) {
                return Str::contains(strtolower($item->title), $searchTermLower) ||
                    Str::contains(strtolower($item->filename), $searchTermLower);
            });
        }

        // Apply sorting
        $allOtherFiles = $this->sortCollection($uploadedOtherFiles);

        // Handle pagination if not getting all for selection
        if (! $getAllForSelection) {
            return $this->paginateCollection($allOtherFiles, 'Other Files');
        }

        return $allOtherFiles;
    }

    public function clearFiles(): void
    {
        $this->uploadingFiles = [];
        $this->uploadErrors = [];
        $this->uploadedFiles = [];
        $this->isProcessingFiles = false;
        $this->processingMessage = '';
    }

    public function clearSearch(): void
    {
        $this->searchTerm = '';
        $this->resetLoadingCounters();
        $this->loadInitialBatch();

        // Emit event to reinitialize intersection observer
        $this->dispatch('searchUpdated');
    }

    /**
     * @param  array<int, mixed>  $selectedItems
     *
     * @return array<int, string>
     */
    private function sanitizeSelectedItems(array $selectedItems): array
    {
        $sanitized = collect($selectedItems)
            ->map(static fn ($id) => trim((string) $id))
            ->filter(static fn ($id) => $id !== '')
            ->unique()
            ->values()
            ->toArray();

        if (! $this->allowMultipleSelection && count($sanitized) > 1) {
            return [reset($sanitized)];
        }

        return $sanitized;
    }

    /**
     * Handle insert triggered from Alpine local selection without server roundtrips on each toggle.
     *
     * @param  array<int, mixed>  $selectedItems
     */
    public function insertSelectedFromClient(string $type, array $selectedItems): void
    {
        $this->insertSelectedInternal($type, $this->sanitizeSelectedItems($selectedItems));
    }

    /**
     * @param  array<int, mixed>  $selectedItems
     */
    public function downloadAndInsertStockImagesFromClient(array $selectedItems): void
    {
        $this->selectedStockImages = $this->sanitizeSelectedItems($selectedItems);
        $this->downloadAndInsertStockImages();
    }

    /**
     * @param  array<int, mixed>  $selectedItems
     */
    public function downloadAndInsertStockVideosFromClient(array $selectedItems): void
    {
        $this->selectedStockVideos = $this->sanitizeSelectedItems($selectedItems);
        $this->downloadAndInsertStockVideos();
    }

    public function insertSelected(string $type): void
    {
        $selectedItems = match ($type) {
            'image'      => $this->selectedImages,
            'video'      => $this->selectedVideos,
            'other'      => $this->selectedOtherFiles,
            'stockImage' => $this->selectedStockImages,
            'stockVideo' => $this->selectedStockVideos,
            default      => []
        };

        $this->insertSelectedInternal($type, $this->sanitizeSelectedItems($selectedItems));
    }

    /**
     * @param  array<int, string>  $selectedItems
     */
    private function insertSelectedInternal(string $type, array $selectedItems): void
    {
        if (empty($selectedItems)) {
            return;
        }

        $mediaItems = match ($type) {
            'image'      => $this->getImages(true),
            'video'      => $this->getVideos(true),
            'other'      => $this->getOtherFiles(true),
            'stockImage' => $this->getStockImages(true),
            'stockVideo' => $this->getStockVideos(true),
            default      => collect()
        };

        $selectedMediaItems = $mediaItems->whereIn('id', $selectedItems);

        // Format the data for frontend consumption
        $formattedItems = $selectedMediaItems->map(function ($item) use ($type) {
            return $this->formatMediaItemForSelection($item, $type);
        });

        // Dispatch an event with the selected items
        $this->dispatch('mediaSelected', [
            'type'  => $type,
            'items' => $formattedItems->toArray(),
        ]);

        // Reset selections and close modal
        match ($type) {
            'image'      => $this->selectedImages = [],
            'video'      => $this->selectedVideos = [],
            'other'      => $this->selectedOtherFiles = [],
            'stockImage' => $this->selectedStockImages = [],
            'stockVideo' => $this->selectedStockVideos = [],
            default      => $this->selectedImages = [],
        };

        $this->closeModal();
    }

    /**
     * Get uploaded files from user's media folder
     */
    protected function getUserUploadedFiles(string $type = 'image'): Collection
    {
        if (! auth()->check()) {
            return collect();
        }

        $userUploadedMediaFolder = 'media/' . ($type === 'image' ? 'images' : 'videos') . '/u-' . auth()->id() . '/';
        $disk = Storage::disk('public');

        if (! $disk->exists($userUploadedMediaFolder)) {
            return collect();
        }

        // Get allowed extensions from settings
        $allowedTypesFromSettings = $this->getConfiguredAllowedTypes();

        // Filter by type (image or video)
        if ($type === 'image') {
            $imageExtensions = ['jpg', 'jpeg', 'png', 'gif', 'webp', 'svg', 'bmp', 'tif', 'tiff', 'ico', 'avif', 'heic', 'heif'];
            $allowedExtensions = array_intersect($allowedTypesFromSettings, $imageExtensions);
        } else {
            $videoExtensions = ['mp4', 'mov', 'avi', 'mkv', 'webm', 'wmv', 'm4v', '3gp', 'mpeg', 'mpg'];
            $allowedExtensions = array_intersect($allowedTypesFromSettings, $videoExtensions);
        }

        $files = $disk->files($userUploadedMediaFolder);

        return collect($files)
            ->filter(function ($file) use ($allowedExtensions) {
                $extension = strtolower(pathinfo($file, PATHINFO_EXTENSION));

                return in_array($extension, $allowedExtensions);
            })
            ->map(function ($file) use ($disk) {
                $filename = basename($file);

                try {
                    $lastModified = $disk->lastModified($file);
                    $createdAt = Carbon::createFromTimestamp($lastModified);
                } catch (Exception $e) {
                    // Fallback to current time if we can't get the file timestamp
                    $createdAt = Carbon::now();
                }

                $fileUrl = url('/uploads/' . $file);

                return (object) [
                    'id'          => 'file_' . md5($file),
                    'title'       => pathinfo($filename, PATHINFO_FILENAME),
                    'filename'    => $filename,
                    'input'       => '',
                    'output_url'  => $fileUrl,
                    'url'         => $fileUrl,
                    'created_at'  => $createdAt,
                    'format_date' => $createdAt->format('M d, Y'),
                    'source'      => 'uploaded',
                    'file_path'   => $file,
                ];
            })
            ->reject(fn ($item) => in_array($item->id, $this->getHiddenUploadedFileIds(), true))
            ->values();
    }

    /**
     * @return array<int, string>
     */
    private function getHiddenUploadedFileIds(): array
    {
        $userId = auth()->id();
        if (! $userId) {
            return [];
        }

        $hidden = Cache::get("content_manager_hidden_files_{$userId}", []);

        return is_array($hidden) ? array_values(array_filter($hidden, static fn ($id) => is_string($id) && $id !== '')) : [];
    }

    private function hideUploadedFile(string $fileId): bool
    {
        $userId = auth()->id();
        if (! $userId || ! str_starts_with($fileId, 'file_')) {
            return false;
        }

        $hidden = $this->getHiddenUploadedFileIds();
        if (in_array($fileId, $hidden, true)) {
            return true;
        }

        $hidden[] = $fileId;
        Cache::forever("content_manager_hidden_files_{$userId}", $hidden);

        return true;
    }

    /**
     * Fetch images with limit and offset for infinite scroll - Enhanced to include uploaded files
     */
    protected function getImages(bool $getAllForSelection = false): Collection
    {
        $searchTerm = trim($this->searchTerm);
        $searchTermLower = strtolower($searchTerm);
        // Use the full result set so merged image pagination (DB + uploads)
        // has stable totals and page slices.
        $dbImages = $this->getDbBackedImagesFromUnion(0, $searchTermLower);

        // Get uploaded files
        $uploadedImages = $this->getUserUploadedFiles('image');

        // Filter uploaded files by search term if provided
        if (! empty($searchTerm)) {
            $uploadedImages = $uploadedImages->filter(function ($item) use ($searchTermLower) {
                return Str::contains(strtolower($item->title), $searchTermLower) ||
                    Str::contains(strtolower($item->filename), $searchTermLower);
            });
        }

        // Merge both collections
        $allImages = $dbImages
            ->concat($uploadedImages);

        // Apply sorting
        $allImages = $this->sortCollection($allImages);

        // Handle pagination if not getting all for selection
        if (! $getAllForSelection) {
            return $this->paginateCollection($allImages, 'Images');
        }

        return $allImages;
    }

    protected function getDbBackedImagesFromUnion(int $windowSize = 0, string $searchTermLower = ''): Collection
    {
        if (! auth()->check()) {
            return collect();
        }

        $searchTerm = trim($this->searchTerm);
        $userId = auth()->id();
        $direction = $this->sortAscDesc === 'desc' ? 'desc' : 'asc';
        $sortAlias = match ($this->sort) {
            'title' => 'sort_title',
            'input' => 'sort_input',
            default => 'created_at',
        };

        $userOpenaiQuery = DB::table('user_openai as uo')
            ->join('openai as og', 'og.id', '=', 'uo.openai_id')
            ->selectRaw("
                'user_openai' as source,
                uo.id as record_id,
                uo.created_at as created_at,
                COALESCE(uo.title, '') as sort_title,
                COALESCE(uo.input, '') as sort_input,
                COALESCE(uo.input, '') as prompt,
                uo.output as image_url,
                NULL as generated_images_json
            ")
            ->where('uo.user_id', $userId)
            ->whereNull('uo.deleted_at')
            ->where('og.type', 'image')
            ->whereNotNull('uo.output')
            ->where('uo.output', '!=', '')
            ->when($searchTerm !== '', function ($query) use ($searchTerm) {
                $query->where(function ($innerQuery) use ($searchTerm) {
                    $innerQuery->where('uo.title', 'like', "%{$searchTerm}%")
                        ->orWhere('uo.input', 'like', "%{$searchTerm}%")
                        ->orWhere('uo.output', 'like', "%{$searchTerm}%");
                });
            });

        $aiImageProEnabled = MarketplaceHelper::isRegistered('ai-image-pro');

        $aiImageProQuery = null;
        if ($aiImageProEnabled) {
            $aiImageProQuery = DB::table('ai_image_pro as aip')
                ->selectRaw("
                    'ai_image_pro' as source,
                    aip.id as record_id,
                    aip.created_at as created_at,
                    COALESCE(aip.prompt, '') as sort_title,
                    COALESCE(aip.prompt, '') as sort_input,
                    COALESCE(aip.prompt, '') as prompt,
                    NULL as image_url,
                    CAST(aip.generated_images AS CHAR) as generated_images_json
                ")
                ->where('aip.user_id', $userId)
                ->whereNull('aip.deleted_at')
                ->where('aip.status', AiImageStatusEnum::COMPLETED->value)
                ->whereNotNull('aip.generated_images')
                // Keep legacy copies visible from user_openai; ai_image_pro should show only native rows here.
                ->whereRaw("NULLIF(JSON_UNQUOTE(JSON_EXTRACT(aip.metadata, '$.legacy_user_openai_id')), '') IS NULL")
                ->when($searchTerm !== '', function ($query) use ($searchTerm) {
                    $query->where(function ($innerQuery) use ($searchTerm) {
                        $innerQuery->where('aip.prompt', 'like', "%{$searchTerm}%")
                            ->orWhere('aip.generated_images', 'like', "%{$searchTerm}%");
                    });
                });
        }

        // Content Manager merges legacy user_openai images with native ai_image_pro rows.
        $unionQuery = ($aiImageProEnabled && $aiImageProQuery !== null)
            ? $aiImageProQuery->unionAll($userOpenaiQuery)
            : $userOpenaiQuery;

        // Chat images are mirrored into ai_image_pro; including both sources duplicates entries in Content Manager.
        if (
            ! $aiImageProEnabled
            && MarketplaceHelper::isRegistered('ai-chat-pro-image-chat')
        ) {
            $aiChatProImageQuery = DB::table('ai_chat_pro_image as acpi')
                ->selectRaw("
                    'ai_chat_pro_image' as source,
                    acpi.id as record_id,
                    acpi.created_at as created_at,
                    COALESCE(acpi.prompt, '') as sort_title,
                    COALESCE(acpi.prompt, '') as sort_input,
                    COALESCE(acpi.prompt, '') as prompt,
                    NULL as image_url,
                    CAST(acpi.generated_images AS CHAR) as generated_images_json
                ")
                ->where('acpi.user_id', $userId)
                ->whereNull('acpi.deleted_at')
                ->where('acpi.status', AiImageStatusEnum::COMPLETED->value)
                ->whereNotNull('acpi.generated_images')
                ->when($searchTerm !== '', function ($query) use ($searchTerm) {
                    $query->where(function ($innerQuery) use ($searchTerm) {
                        $innerQuery->where('acpi.prompt', 'like', "%{$searchTerm}%")
                            ->orWhere('acpi.generated_images', 'like', "%{$searchTerm}%");
                    });
                });

            $unionQuery->unionAll($aiChatProImageQuery);
        }

        $rows = DB::query()
            ->fromSub($unionQuery, 'db_images')
            ->orderBy($sortAlias, $direction)
            ->orderBy('record_id', 'desc')
            ->when($windowSize > 0, function ($query) use ($windowSize) {
                $query->limit($windowSize);
            })
            ->get();

        return $this->normalizeUnionImageRows($rows, $searchTermLower);
    }

    protected function normalizeUnionImageRows(Collection $rows, string $searchTermLower = ''): Collection
    {
        return $rows->flatMap(function ($row) use ($searchTermLower) {
            $source = (string) ($row->source ?? '');
            $recordId = (int) ($row->record_id ?? 0);
            $prompt = (string) ($row->prompt ?? '');
            $createdAt = $row->created_at ? Carbon::parse($row->created_at) : now();

            if ($source === 'user_openai') {
                $imageUrl = (string) ($row->image_url ?? '');
                if ($imageUrl === '' || $this->isVideoPath($imageUrl)) {
                    return [];
                }

                if (
                    $searchTermLower !== ''
                    && ! Str::contains(strtolower((string) ($row->sort_title ?? '')), $searchTermLower)
                    && ! Str::contains(strtolower((string) ($row->sort_input ?? '')), $searchTermLower)
                    && ! Str::contains(strtolower($imageUrl), $searchTermLower)
                ) {
                    return [];
                }

                return [(object) [
                    'id'          => $recordId,
                    'title'       => (string) ($row->sort_title ?? ''),
                    'input'       => (string) ($row->sort_input ?? ''),
                    'output_url'  => $imageUrl,
                    'url'         => $imageUrl,
                    'created_at'  => $createdAt,
                    'format_date' => $createdAt->format('M d, Y'),
                    'source'      => 'database',
                ]];
            }

            $generatedImages = json_decode((string) ($row->generated_images_json ?? '[]'), true);
            if (! is_array($generatedImages)) {
                return [];
            }

            $normalizedItems = [];
            foreach ($generatedImages as $index => $generatedImage) {
                if (! is_string($generatedImage) || trim($generatedImage) === '' || $this->isVideoPath($generatedImage)) {
                    continue;
                }

                if (
                    $searchTermLower !== ''
                    && ! Str::contains(strtolower($prompt), $searchTermLower)
                    && ! Str::contains(strtolower($generatedImage), $searchTermLower)
                ) {
                    continue;
                }

                $normalizedItems[] = (object) [
                    'id'          => "{$source}_{$recordId}_{$index}",
                    'title'       => $this->generateTitleFromPrompt($prompt),
                    'input'       => $prompt,
                    'output_url'  => $generatedImage,
                    'url'         => $generatedImage,
                    'created_at'  => $createdAt,
                    'format_date' => $createdAt->format('M d, Y'),
                    'source'      => $source,
                    'generator'   => (object) [
                        'id'    => null,
                        'type'  => 'image',
                        'title' => $source === 'ai_image_pro' ? 'AI Image Pro' : 'AI Chat Pro Image Chat',
                    ],
                ];
            }

            return $normalizedItems;
        })->values();
    }

    private function isVideoPath(string $url): bool
    {
        $videoExtensions = ['mp4', 'webm', 'mov', 'avi', 'mkv', 'flv', 'wmv', 'm4v'];
        $extension = strtolower(pathinfo(parse_url($url, PHP_URL_PATH) ?? '', PATHINFO_EXTENSION));

        return in_array($extension, $videoExtensions, true);
    }

    /**
     * Fetch stock images with limit and offset for infinite scroll
     */
    protected function getStockImages(bool $getAllForSelection = false): Collection
    {
        $searchTerm = trim($this->searchTerm);
        if (empty($searchTerm)) {
            $this->totalStockImagesCount = 0;

            return collect();
        }

        $perPage = $this->getPerPageForFilter('Stock Images');
        $page = max(1, $this->currentPage);

        try {
            $response = Http::withHeaders([
                'Authorization' => setting('pexels_api_key'),
            ])->get('https://api.pexels.com/v1/search', [
                'query'    => $searchTerm,
                'per_page' => $perPage,
                'page'     => $page,
            ]);

            if ($response->successful()) {
                $data = $response->json();
                $this->totalStockImagesCount = (int) ($data['total_results'] ?? 0);

                return collect($data['photos'] ?? [])->map(function ($photo) {
                    return (object) [
                        'id'          => 'pexels_' . $photo['id'],
                        'title'       => $photo['alt'] ?: "Photo by {$photo['photographer']}",
                        'url'         => $photo['src']['original'],
                        'thumbnail'   => $photo['src']['medium'],
                        'source'      => 'pexels',
                        'created_at'  => now(),
                        'format_date' => now()->format('M d, Y'),
                    ];
                });
            }
        } catch (Exception $e) {
            Log::error('Pexels API Error: ' . $e->getMessage());
        }

        $this->totalStockImagesCount = 0;

        return collect();
    }

    /**
     * Fetch videos from all DB sources in one globally-sorted union (fixes pagination).
     */
    protected function getDbBackedVideosFromUnion(int $windowSize = 0, string $searchTerm = ''): Collection
    {
        if (! auth()->check()) {
            return collect();
        }

        $userId = auth()->id();
        $direction = $this->sortAscDesc === 'desc' ? 'desc' : 'asc';
        $sortAlias = match ($this->sort) {
            'title' => 'sort_title',
            'input' => 'sort_input',
            default => 'created_at',
        };

        $userOpenaiQuery = DB::table('user_openai as uo')
            ->join('openai as og', 'og.id', '=', 'uo.openai_id')
            ->selectRaw("
                'user_openai' as source,
                uo.id as record_id,
                uo.created_at as created_at,
                COALESCE(uo.title, '') as sort_title,
                COALESCE(uo.input, '') as sort_input,
                COALESCE(uo.input, '') as prompt,
                uo.output as video_url,
                NULL as model_name,
                NULL as request_id,
                0 as is_demo
            ")
            ->where('uo.user_id', $userId)
            ->whereNull('uo.deleted_at')
            ->where('uo.status', 'COMPLETED')
            ->where('og.type', 'video')
            ->whereNotNull('uo.output')
            ->where('uo.output', '!=', '')
            ->when($searchTerm !== '', function ($query) use ($searchTerm) {
                $query->where(function ($innerQuery) use ($searchTerm) {
                    $innerQuery->where('uo.title', 'like', "%{$searchTerm}%")
                        ->orWhere('uo.input', 'like', "%{$searchTerm}%")
                        ->orWhere('uo.output', 'like', "%{$searchTerm}%");
                });
            });

        $unionQuery = $userOpenaiQuery;

        if (class_exists(UserFall::class)) {
            $userFallQuery = DB::table('user_fall as uf')
                ->selectRaw("
                    'userfall' as source,
                    uf.id as record_id,
                    uf.created_at as created_at,
                    '' as sort_title,
                    COALESCE(uf.prompt, '') as sort_input,
                    COALESCE(uf.prompt, '') as prompt,
                    uf.video_url as video_url,
                    COALESCE(uf.model, 'veo2') as model_name,
                    uf.request_id as request_id,
                    COALESCE(uf.is_demo, 0) as is_demo
                ")
                ->where('uf.user_id', $userId)
                ->whereNull('uf.deleted_at')
                ->whereIn('uf.status', ['complete', 'completed'])
                ->whereNotNull('uf.video_url')
                ->where('uf.video_url', '!=', '')
                ->when($searchTerm !== '', function ($query) use ($searchTerm) {
                    $query->where('uf.prompt', 'like', "%{$searchTerm}%");
                });

            $unionQuery = $unionQuery->unionAll($userFallQuery);
        }

        $exportedQuery = DB::table('exported_videos as ev')
            ->selectRaw("
                'exported' as source,
                ev.id as record_id,
                ev.created_at as created_at,
                COALESCE(ev.title, '') as sort_title,
                '' as sort_input,
                COALESCE(ev.title, '') as prompt,
                ev.video_url as video_url,
                NULL as model_name,
                NULL as request_id,
                0 as is_demo
            ")
            ->where('ev.user_id', $userId)
            ->where('ev.status', 'completed')
            ->whereNotNull('ev.video_url')
            ->where('ev.video_url', '!=', '')
            ->when($searchTerm !== '', function ($query) use ($searchTerm) {
                $query->where('ev.title', 'like', "%{$searchTerm}%");
            });

        $unionQuery = $unionQuery->unionAll($exportedQuery);

        $rows = DB::query()
            ->fromSub($unionQuery, 'db_videos')
            ->orderBy($sortAlias, $direction)
            ->orderBy('record_id', 'desc')
            ->when($windowSize > 0, function ($query) use ($windowSize) {
                $query->limit($windowSize);
            })
            ->get();

        return $this->normalizeUnionVideoRows($rows);
    }

    protected function normalizeUnionVideoRows(Collection $rows): Collection
    {
        return $rows->map(function ($row) {
            $source = (string) ($row->source ?? '');
            $recordId = (int) ($row->record_id ?? 0);
            $videoUrl = (string) ($row->video_url ?? '');
            $prompt = (string) ($row->prompt ?? '');
            $createdAt = $row->created_at ? Carbon::parse($row->created_at) : now();

            if ($videoUrl === '' || ! $this->isVideoPath($videoUrl)) {
                // Keep entries without a video extension (e.g. some generator outputs).
                if ($videoUrl === '') {
                    return null;
                }
            }

            $id = match ($source) {
                'userfall'   => 'userfall_' . $recordId,
                'exported'   => 'exported_' . $recordId,
                default      => (string) $recordId,
            };

            $title = match ($source) {
                'userfall' => $this->generateTitleFromPrompt($prompt),
                'exported' => (string) ($row->sort_title ?? '') ?: __('Exported Video'),
                default    => (string) ($row->sort_title ?? '') ?: $this->generateTitleFromPrompt($prompt),
            };

            $modelName = (string) ($row->model_name ?? 'veo2');
            $generatorTitle = match ($source) {
                'userfall' => ucfirst($modelName) . ' Video',
                'exported' => __('Exported Video'),
                default    => __('Video'),
            };

            return (object) [
                'id'          => $id,
                'title'       => $title,
                'input'       => (string) ($row->sort_input ?? ''),
                'output'      => $videoUrl,
                'output_url'  => $videoUrl,
                'url'         => $videoUrl,
                'created_at'  => $createdAt,
                'format_date' => $createdAt->format('M d, Y'),
                'source'      => $source === 'user_openai' ? 'database' : $source,
                'model'       => $source === 'userfall' ? $modelName : null,
                'request_id'  => $row->request_id ?? null,
                'is_demo'     => (int) ($row->is_demo ?? 0),
                'generator'   => (object) [
                    'id'    => null,
                    'type'  => 'video',
                    'title' => $generatorTitle,
                ],
            ];
        })->filter()->values();
    }

    /**
     * Fetch videos with pagination - DB sources via union, plus uploaded files.
     */
    protected function getVideos(bool $getAllForSelection = false): Collection
    {
        if (! $getAllForSelection && $this->activeFilter !== 'Videos') {
            return collect();
        }

        $searchTerm = trim($this->searchTerm);

        try {
            // Load the full merged set so page offsets match totalVideosCount (windowed DB limits caused duplicate pages).
            $dbVideos = $this->getDbBackedVideosFromUnion(0, $searchTerm);

            $uploadedVideos = $this->getUserUploadedFiles('video');

            if ($searchTerm !== '') {
                $searchTermLower = strtolower($searchTerm);
                $uploadedVideos = $uploadedVideos->filter(function ($item) use ($searchTermLower) {
                    return Str::contains(strtolower($item->title ?? ''), $searchTermLower)
                        || Str::contains(strtolower($item->filename ?? ''), $searchTermLower);
                });
            }

            $allVideos = $this->sortCollection($dbVideos->concat($uploadedVideos));

            if (! $getAllForSelection) {
                return $this->paginateCollection($allVideos, 'Videos');
            }

            return $allVideos;
        } catch (Exception $e) {
            Log::error('Error in getVideos(): ' . $e->getMessage());

            return collect();
        }
    }

    /**
     * Sort a collection based on current sort settings
     */
    protected function sortCollection(Collection $collection): Collection
    {
        $sortField = $this->sort;
        $direction = $this->sortAscDesc === 'desc';

        return $collection->sortBy(function ($item) use ($sortField) {
            switch ($sortField) {
                case 'title':
                    return $item->title ?? $item->filename ?? '';
                case 'input':
                    return $item->input ?? '';
                case 'created_at':
                default:
                    return $item->created_at;
            }
        }, SORT_REGULAR, $direction)->values();
    }

    private function getPerPageForFilter(string $filter): int
    {
        return match ($filter) {
            'Videos'       => max(1, max(6, (int) floor($this->loadPerBatch / 2))),
            'Stock Images' => max(1, (int) setting('pexels_image_count', 20)),
            'Stock Videos' => max(1, (int) setting('pexels_video_count', 6)),
            default        => max(1, $this->loadPerBatch),
        };
    }

    private function getWindowSizeForFilter(string $filter): int
    {
        return max(1, $this->currentPage) * $this->getPerPageForFilter($filter);
    }

    private function applyOpenaiSort(Builder $query): void
    {
        $direction = $this->sortAscDesc === 'desc' ? 'desc' : 'asc';
        $sortField = match ($this->sort) {
            'title' => 'title',
            'input' => 'input',
            default => 'created_at',
        };
        $query->orderBy($sortField, $direction);
    }

    private function applyPromptSort(Builder $query): void
    {
        $direction = $this->sortAscDesc === 'desc' ? 'desc' : 'asc';
        $sortField = $this->sort === 'created_at' ? 'created_at' : 'prompt';
        $query->orderBy($sortField, $direction);
    }

    private function paginateCollection(Collection $items, string $filter, bool $updateTotal = true): Collection
    {
        $perPage = $this->getPerPageForFilter($filter);
        $totalCount = $updateTotal
            ? $items->count()
            : match ($filter) {
                'Images'      => $this->totalImagesCount,
                'Videos'      => $this->totalVideosCount,
                'Other Files' => $this->totalOtherFilesCount,
                default       => $items->count(),
            };
        $maxPage = max(1, (int) ceil($totalCount / $perPage));
        $this->currentPage = min(max(1, $this->currentPage), $maxPage);
        $offset = ($this->currentPage - 1) * $perPage;

        if ($updateTotal) {
            if ($filter === 'Images') {
                $this->totalImagesCount = $items->count();
            } elseif ($filter === 'Videos') {
                $this->totalVideosCount = $items->count();
            } elseif ($filter === 'Other Files') {
                $this->totalOtherFilesCount = $items->count();
            }
        }

        if ($filter === 'Images') {
            $this->hasMoreImages = $this->currentPage < $maxPage;
        } elseif ($filter === 'Videos') {
            $this->hasMoreVideos = $this->currentPage < $maxPage;
        } elseif ($filter === 'Other Files') {
            $this->hasMoreOtherFiles = $this->currentPage < $maxPage;
        }

        return $items->slice($offset, $perPage)->values();
    }

    public function deleteMedia(string $type, string $id): void
    {
        if (Helper::appIsDemo()) {
            $this->dispatch('mediaDeleteResult', [
                'message' => __('This action is disabled in the demo mode.'),
                'type'    => 'error',
            ]);

            return;
        }

        $id = trim($id);
        if ($id === '') {
            return;
        }

        $deleted = match ($type) {
            'image' => $this->deleteImageById($id),
            'video' => $this->deleteVideoById($id),
            'other' => $this->deleteOtherFileById($id),
            default => false,
        };

        if ($deleted) {
            $this->removeDeletedIdFromSelection($type, $id);
            $this->adjustPageAfterDelete($type);
            $this->dispatch('mediaDeleteResult', [
                'message' => __('File deleted successfully'),
                'type'    => 'success',
            ]);
        } else {
            $this->dispatch('mediaDeleteResult', [
                'message' => __('Failed to delete file'),
                'type'    => 'error',
            ]);
        }
    }

    private function adjustPageAfterDelete(string $type): void
    {
        $filter = match ($type) {
            'image' => 'Images',
            'video' => 'Videos',
            'other' => 'Other Files',
            default => null,
        };

        if ($filter === null) {
            return;
        }

        $items = match ($type) {
            'image' => $this->getImages(true),
            'video' => $this->getVideos(true),
            'other' => $this->getOtherFiles(true),
            default => collect(),
        };

        $perPage = $this->getPerPageForFilter($filter);
        $maxPage = max(1, (int) ceil($items->count() / $perPage));
        $this->currentPage = min($this->currentPage, $maxPage);
    }

    private function removeDeletedIdFromSelection(string $type, string $id): void
    {
        $property = match ($type) {
            'image' => 'selectedImages',
            'video' => 'selectedVideos',
            'other' => 'selectedOtherFiles',
            default => null,
        };

        if ($property === null) {
            return;
        }

        $this->{$property} = array_values(array_filter(
            $this->{$property},
            static fn ($selectedId) => (string) $selectedId !== $id
        ));
    }

    private function deleteImageById(string $id): bool
    {
        if (str_starts_with($id, 'file_')) {
            return $this->deleteUploadedFileById($id, ['image']);
        }

        if (preg_match('/^ai_image_pro_(\d+)_(\d+)$/', $id, $matches)) {
            return $this->deleteAiImageProImage((int) $matches[1], (int) $matches[2]);
        }

        if (preg_match('/^ai_chat_pro_image_(\d+)_(\d+)$/', $id, $matches)) {
            return $this->deleteAiChatProImage((int) $matches[1], (int) $matches[2]);
        }

        if (ctype_digit($id)) {
            return $this->deleteUserOpenaiRecord((int) $id);
        }

        return false;
    }

    private function deleteVideoById(string $id): bool
    {
        if (str_starts_with($id, 'file_')) {
            return $this->deleteUploadedFileById($id, ['video']);
        }

        if (str_starts_with($id, 'userfall_')) {
            $recordId = (int) substr($id, strlen('userfall_'));

            return $this->deleteUserFallVideo($recordId);
        }

        if (str_starts_with($id, 'exported_')) {
            $recordId = (int) substr($id, strlen('exported_'));

            return $this->deleteExportedVideo($recordId);
        }

        if (ctype_digit($id)) {
            return $this->deleteUserOpenaiRecord((int) $id);
        }

        return false;
    }

    private function deleteOtherFileById(string $id): bool
    {
        if (! str_starts_with($id, 'file_')) {
            return false;
        }

        return $this->deleteUploadedFileById($id, ['other']);
    }

    /**
     * @param  array<int, string>  $types
     */
    private function deleteUploadedFileById(string $id, array $types): bool
    {
        $hash = substr($id, 5);
        if ($hash === '') {
            return false;
        }

        $userId = auth()->id();
        if (! $userId) {
            return false;
        }

        $folders = [];
        foreach ($types as $type) {
            $folders[] = match ($type) {
                'image' => 'media/images/u-' . $userId . '/',
                'video' => 'media/videos/u-' . $userId . '/',
                'other' => 'media/other/u-' . $userId . '/',
                default => null,
            };
        }

        $disk = Storage::disk('public');

        foreach (array_filter($folders) as $folder) {
            if (! $disk->exists($folder)) {
                continue;
            }

            foreach ($disk->files($folder) as $file) {
                if (md5($file) !== $hash) {
                    continue;
                }

                $fileId = 'file_' . md5($file);

                if (in_array('other', $types, true) && ! in_array('image', $types, true) && ! in_array('video', $types, true)) {
                    return $disk->delete($file);
                }

                return $this->hideUploadedFile($fileId);
            }
        }

        return false;
    }

    private function deleteUserOpenaiRecord(int $recordId): bool
    {
        $record = UserOpenai::query()
            ->where('user_id', auth()->id())
            ->find($recordId);

        if (! $record) {
            return false;
        }

        return (bool) $record->delete();
    }

    private function deleteAiImageProImage(int $recordId, int $imageIndex): bool
    {
        if (! MarketplaceHelper::isRegistered('ai-image-pro')) {
            return false;
        }

        $record = AiImageProModel::query()
            ->where('user_id', auth()->id())
            ->find($recordId);

        if (! $record) {
            return false;
        }

        $images = $record->generated_images ?? [];
        if (! $this->removeGeneratedImageAtIndex($images, $imageIndex)) {
            return false;
        }

        if ($images === []) {
            $record->delete();
        } else {
            $record->generated_images = $images;
            $record->save();
        }

        UserOpenai::query()
            ->where('user_id', auth()->id())
            ->where('slug', "ai-image-pro-{$recordId}-{$imageIndex}")
            ->delete();

        return true;
    }

    private function deleteAiChatProImage(int $recordId, int $imageIndex): bool
    {
        if (! MarketplaceHelper::isRegistered('ai-chat-pro-image-chat')) {
            return false;
        }

        $record = AiChatProImageModel::query()
            ->where('user_id', auth()->id())
            ->find($recordId);

        if (! $record) {
            return false;
        }

        $images = $record->generated_images ?? [];
        if (! $this->removeGeneratedImageAtIndex($images, $imageIndex)) {
            return false;
        }

        if ($images === []) {
            $record->delete();
        } else {
            $record->generated_images = $images;
            $record->save();
        }

        UserOpenai::query()
            ->where('user_id', auth()->id())
            ->where('slug', "ai-chat-pro-image-chat-{$recordId}-{$imageIndex}")
            ->delete();

        return true;
    }

    /**
     * @param  array<int|string, mixed>  $images
     */
    private function removeGeneratedImageAtIndex(array &$images, int $imageIndex): bool
    {
        if (array_key_exists($imageIndex, $images)) {
            unset($images[$imageIndex]);
        } elseif (array_key_exists((string) $imageIndex, $images)) {
            unset($images[(string) $imageIndex]);
        } else {
            return false;
        }

        $images = array_values(array_filter(
            $images,
            static fn ($image) => is_string($image) && trim($image) !== ''
        ));

        return true;
    }

    private function deleteUserFallVideo(int $recordId): bool
    {
        if (! class_exists(UserFall::class)) {
            return false;
        }

        $video = UserFall::query()
            ->where('user_id', auth()->id())
            ->find($recordId);

        if (! $video) {
            return false;
        }

        return (bool) $video->delete();
    }

    private function deleteExportedVideo(int $recordId): bool
    {
        $video = ExportedVideo::query()
            ->where('user_id', auth()->id())
            ->find($recordId);

        if (! $video) {
            return false;
        }

        return (bool) $video->delete();
    }

    public function render()
    {
        $images = collect();
        $videos = collect();
        $otherFiles = collect();
        $stockImages = collect();
        $stockVideos = collect();

        if ($this->showModal) {
            if ($this->activeFilter === 'Images') {
                $images = $this->getImages();
            } elseif ($this->activeFilter === 'Videos') {
                $videos = $this->getVideos();
            } elseif ($this->activeFilter === 'Other Files') {
                $otherFiles = $this->getOtherFiles();
            } elseif ($this->activeFilter === 'Stock Images') {
                $stockImages = $this->getStockImages();
            } elseif ($this->activeFilter === 'Stock Videos') {
                $stockVideos = $this->getStockVideos();
            }
        }

        return view('livewire.media-manager-modal', [
            'images'              => $images,
            'videos'              => $videos,
            'otherFiles'          => $otherFiles,
            'stockImages'         => $stockImages,
            'stockVideos'         => $stockVideos,
            'currentPage'         => $this->currentPage,
            'perPage'             => $this->getPerPageForFilter($this->activeFilter),
            'totalImagesCount'    => $this->totalImagesCount,
            'totalVideosCount'    => $this->totalVideosCount,
            'totalOtherFilesCount'=> $this->totalOtherFilesCount,
            'totalStockImagesCount'=> $this->totalStockImagesCount,
            'totalStockVideosCount'=> $this->totalStockVideosCount,
        ]);
    }

    /**
     * Prefer the real storage filename over prompt-based titles from generated media.
     */
    private function resolveMediaFilename(object $item): ?string
    {
        $filename = $item->filename ?? null;
        if (is_string($filename) && $filename !== '') {
            return $filename;
        }

        $url = (string) ($item->output_url ?? $item->url ?? '');
        if ($url !== '') {
            $basename = basename(parse_url($url, PHP_URL_PATH) ?: '');
            if ($basename !== '' && $basename !== '.' && str_contains($basename, '.')) {
                return $basename;
            }
        }

        if (! empty($item->extension)) {
            $base = $item->title ?? $item->input ?? 'file';

            return $base . '.' . $item->extension;
        }

        return null;
    }

    /**
     * @return array<string, mixed>
     */
    private function formatMediaItemForSelection(object $item, string $type): array
    {
        $filename = $this->resolveMediaFilename($item);

        return [
            'id'         => $item->id,
            'url'        => $item->output_url ?? $item->url,
            'title'      => $item->title ?? $item->input ?? $filename,
            'filename'   => $filename,
            'input'      => $item->input ?? '',
            'extension'  => $item->extension ?? '',
            'type'       => $type,
            'created_at' => $item->created_at ?? null,
            'duration'   => isset($item->duration) ? (float) $item->duration : null,
        ];
    }

    /**
     * Generate a title from a prompt by taking the first few words
     */
    private function generateTitleFromPrompt(?string $prompt): string
    {
        $prompt = $prompt ?? '';
        $words = explode(' ', trim($prompt));
        $titleWords = array_slice($words, 0, 6); // Take first 6 words
        $title = implode(' ', $titleWords);

        // Add ellipsis if the prompt was longer
        if (count($words) > 6) {
            $title .= '...';
        }

        return $title ?: 'Untitled Video';
    }

    public function isCardDisabled(string $type): bool
    {
        if (in_array('all', $this->allowedTypes, true)) {
            return false;
        }

        $mapping = [
            'image' => ['image'],
            'video' => ['video'],
            'other' => ['file'],
            'file'  => ['other'],
        ];

        $allowed = array_merge(...array_values(array_intersect_key($mapping, array_flip($this->allowedTypes))));

        return ! in_array($type, $allowed, true);
    }
}
