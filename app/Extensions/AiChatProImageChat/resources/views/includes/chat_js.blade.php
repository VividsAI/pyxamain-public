<script>
    var chatid = @json($list)[0]?.id;
    $(`#chat_${chatid}`).addClass('active').siblings().removeClass('active');
    const category = @json($category);
    const openai_model = '{!! $setting->openai_default_model !!}';
    const prompt_prefix = document.getElementById("prompt_prefix")?.value;

    let messages = [];
    let training = [];

    @if ($chat_completions != null)
        training = @json($chat_completions);
    @endif

    messages.push({
        role: "assistant",
        content: prompt_prefix
    });

    @if ($lastThreeMessage != null)
        @foreach ($lastThreeMessage as $entry)
            message = {
                role: "user",
                content: @json($entry->input)
            };
            messages.push(message);
            message = {
                role: "assistant",
                content: @json(str_replace('/http', 'http', $entry->output))
            };
            messages.push(message);
        @endforeach
    @endif
</script>

<script src="{{ custom_theme_url('/assets/js/panel/openai_chat.js?v=' . time()) }}"></script>

<script>
    @if (count($list) === 0)
        window.addEventListener("load", (event) => {
            return startNewChat(
                {{ $category->id }},
                '{{ LaravelLocalization::getCurrentLocale() }}',
                'chatpro-image'
            );
        });
    @endif

    function gptImage2AllowedResolutions(aspectRatio) {
        const ratio = (aspectRatio || '1:1').toString();

        if (ratio === '' || ratio === 'auto') {
            return ['1k'];
        }

        if (ratio === '1:1') {
            return ['1k', '2k'];
        }

        return ['1k', '2k', '4k'];
    }

    function resolveGptImage2Resolution(formData) {
        const res = (formData.get('resolution') || '1K').toString().trim().toLowerCase();
        const aspectRatio = (formData.get('aspect_ratio') || '1:1').toString();
        const allowed = gptImage2AllowedResolutions(aspectRatio);

        if (allowed.includes(res)) {
            return res;
        }

        return allowed[allowed.length - 1] || '1k';
    }

    // Keep chat image payload aligned with AI Image Pro submit behavior.
    function resolveConcreteImageModel(selectedModel, formData) {
        if (selectedModel === 'nano-banana-pro') {
            const resolution = (formData.get('resolution') || '1K').toString().trim().toLowerCase();
            const normalized = ['1k', '2k', '4k'].includes(resolution) ? resolution : '1k';
            return `nano-banana-pro/${normalized}`;
        }
        if (selectedModel === 'nano-banana-2') {
            const resolution = (formData.get('resolution') || '1K').toString().trim().toLowerCase();
            const normalized = ['1k', '2k', '4k'].includes(resolution) ? resolution : '1k';
            return `nano-banana-2/${normalized}`;
        }
        if (selectedModel === 'gpt-image') {
            const quality = (formData.get('quality') || 'medium').toString().trim().toLowerCase();
            return `gpt-image-1.5/${quality === 'high' ? 'high' : 'medium'}`;
        }
        if (selectedModel === 'gpt-image-t2i') {
            const quality = (formData.get('quality') || 'medium').toString().trim().toLowerCase();
            return `gpt-image-1.5-text-to-image/${quality === 'high' ? 'high' : 'medium'}`;
        }
        if (selectedModel === 'gpt-image-2-text-to-image') {
            return `gpt-image-2-text-to-image-${resolveGptImage2Resolution(formData)}`;
        }
        if (selectedModel === 'gpt-image-2-image-to-image') {
            return `gpt-image-2-image-to-image-${resolveGptImage2Resolution(formData)}`;
        }
        if (selectedModel === 'seedream/5-lite-text-to-image') {
            const quality = (formData.get('quality') || 'basic').toString().trim().toLowerCase();
            return `seedream/5-lite-text-to-image-${quality === 'high' ? 'high' : 'basic'}`;
        }
        if (selectedModel === 'seedream/5-lite-image-to-image') {
            const quality = (formData.get('quality') || 'basic').toString().trim().toLowerCase();
            return `seedream/5-lite-image-to-image-${quality === 'high' ? 'high' : 'basic'}`;
        }
        if (selectedModel === 'ideogram-v3') {
            const speed = (formData.get('rendering_speed') || 'BALANCED').toString().trim().toUpperCase();
            const normalized = ['TURBO', 'BALANCED', 'QUALITY'].includes(speed) ? speed : 'BALANCED';
            return `ideogram/v3-text-to-image/${normalized}`;
        }
        if (selectedModel === 'ideogram-character') {
            const speed = (formData.get('rendering_speed') || 'balanced').toString().trim().toLowerCase();
            const normalizedSpeed = ['turbo', 'balanced', 'quality'].includes(speed) ? speed : 'balanced';
            const numImages = (formData.get('num_images') || '1').toString().trim();
            const normalizedNum = ['1', '2', '3', '4'].includes(numImages) ? numImages : '1';
            return `ideogram/character/${normalizedSpeed}/${normalizedNum}`;
        }
        if (selectedModel === 'imagen-4-fast') {
            const numImages = (formData.get('num_images') || '1').toString().trim();
            const normalizedNum = ['1', '2', '3', '4'].includes(numImages) ? numImages : '1';
            return `google/imagen4-fast/${normalizedNum}`;
        }
        if (selectedModel === 'flux1-kontext') {
            const tier = (formData.get('tier') || 'pro').toString().trim().toLowerCase();
            return `flux1-kontext-${tier === 'max' ? 'max' : 'pro'}`;
        }
        if (selectedModel === 'wan/2-7-image-pro') {
            const resolution = (formData.get('resolution') || '2K').toString().trim().toLowerCase();
            const normalized = ['1k', '2k', '4k'].includes(resolution) ? resolution : '2k';
            return `wan/2-7-image-pro-${normalized}`;
        }
        return selectedModel;
    }

    function formDataHasImageReferenceUpload(formData) {
        const refs = formData.getAll('image_reference[]').concat(formData.getAll('image_reference'));

        return refs.some(item => item instanceof File && item.type?.startsWith('image/'));
    }

    function findLatestGeneratedImageInConversation() {
        const images = document.querySelectorAll('.lqd-chat-ai-bubble .chat-content img');
        if (!images.length) {
            return null;
        }

        for (let i = images.length - 1; i >= 0; i--) {
            const src = images[i]?.currentSrc || images[i]?.src;
            if (!src || src.startsWith('blob:') || src.startsWith('data:')) {
                continue;
            }

            return src;
        }

        return null;
    }

    function getLatestGeneratedImageUrl() {
        return findLatestGeneratedImageInConversation()
            || Alpine.store('chatsV2')?.lastGeneratedImageUrl
            || null;
    }

    function attachLatestGeneratedImageReference(formData) {
        if (formDataHasImageReferenceUpload(formData)) {
            return;
        }

        const reimagineUrl = (formData.get('reimagine_image_url') || '').toString().trim();
        if (reimagineUrl) {
            return;
        }

        const latestUrl = getLatestGeneratedImageUrl();
        if (!latestUrl) {
            return;
        }

        formData.append('image_reference', latestUrl);
    }

    function normalizeChatImageFormData(form, formData) {
        const chatsV2Store = Alpine.store('chatsV2');
        const currentModel = chatsV2Store?.currentModel || null;
        const selectedModel = chatsV2Store?.selectedModel || formData.get('model') || '';
        const formComponentEl = form.querySelector('[x-data*="aiImageProChatGeneratorForm"]');
        const formComponentData = formComponentEl ? Alpine.$data(formComponentEl) : null;
        const formValues = formComponentData?.formValues || {};

        // Ensure each current model input has a deterministic value (default if empty).
        (currentModel?.inputs || []).forEach((input) => {
            if (!input?.name || input.type === 'image' || input.type === 'file') return;

            const currentValue = formData.get(input.name);
            const currentValueIsEmptyString = typeof currentValue === 'string' && currentValue.trim() === '';
            const fallbackValue =
                formValues[input.name] !== undefined && formValues[input.name] !== null && formValues[input.name] !== ''
                    ? formValues[input.name]
                    : input.default;

            if (currentValue === null || currentValueIsEmptyString) {
                if (fallbackValue !== undefined && fallbackValue !== null && fallbackValue !== '') {
                    formData.set(input.name, String(fallbackValue));
                }
            }
        });

        if (selectedModel === 'ideogram-character') {
            formData.set('num_images', '1');
        }

        if (selectedModel === 'wan/2-7-image-pro') {
            formData.set('n', '1');
            formData.set('enable_sequential', '0');
            formData.set('thinking_mode', '0');
            formData.set('image_count', '1');
        }

        (currentModel?.inputs || []).filter((input) => input?.type === 'checkbox').forEach((input) => {
            const rawValue = formValues[input.name];
            const normalized = rawValue === true || rawValue === 1 || rawValue === '1' || rawValue === 'true' || rawValue === 'on';
            formData.set(input.name, normalized ? '1' : '0');
        });

        if (selectedModel === 'wan/2-7-image-pro') {
            const palette = Array.isArray(formValues.color_palette) ? formValues.color_palette : [];
            formData.set('color_palette', JSON.stringify(palette));
            formData.set('thinking_mode', '0');
            formData.delete('aspect_ratio');
        }

        // Match AI Image Pro model serialization (grouped key -> concrete key).
        if (selectedModel) {
            formData.set('model', resolveConcreteImageModel(selectedModel, formData));
        }
        formData.set('engine', currentModel?.engine || (formData.get('engine') || ''));
        formData.set('slug', currentModel?.slug || (formData.get('slug') || ''));
    }

    function finishImageChatStreamResponse(responseObj) {
        if (!responseObj) {
            return;
        }

        responseObj.responseStreaming = false;
        responseObj.abortController = null;

        if (responseObj.bubbleEl) {
            responseObj.bubbleEl.classList.remove('loading', 'animating-words', 'streaming-on');
            responseObj.bubbleEl.classList.add('streaming-started', 'animating-words-done');
        }

        if (typeof switchGenerateButtonsStatus === 'function') {
            const stillStreaming = typeof aiResponses !== 'undefined'
                && Array.isArray(aiResponses)
                && aiResponses.some(res => res?.responseStreaming);

            switchGenerateButtonsStatus(stillStreaming);
        }
    }

    // sendRequest function for chat_js.blade.php

    function sendRequest(type, images, responseObj, sharedMessageUUID = null) {
        const form = document.querySelector('#chatImageProForm');

        if (!form) {
            return toastr.error('{{ __('Could not find the form element') }}');
        };

        const formComponentEl = form.querySelector('[x-data*="aiImageProChatGeneratorForm"]');
        const formAlpine = formComponentEl ? Alpine.$data(formComponentEl) : null;

        if (formAlpine && typeof formAlpine.hasEnoughCredits === 'function' && !formAlpine.hasEnoughCredits()) {
            if (typeof switchGenerateButtonsStatus === 'function') {
                switchGenerateButtonsStatus(false);
            }

            return toastr.error(@json(__('You do not have enough image credits for the selected model.')));
        }

        const formData = new FormData(form);
        normalizeChatImageFormData(form, formData);
        attachLatestGeneratedImageReference(formData);

        // Save important hidden values before reset
        const chatId = form.querySelector('#chat_id')?.value;
        const chatType = form.querySelector('#chatType')?.value || form.querySelector('[name="chatType"]')?.value;

        if (form.elements.prompt) {
            form.elements.prompt.value = '';
        }
        if (form.elements.reimagine_image_url) {
            form.elements.reimagine_image_url.value = '';
        }
        if (form.elements.reimagine_prompt) {
            form.elements.reimagine_prompt.value = '';
        }
        if (form.elements.image_reference) {
            form.elements.image_reference.value = '';
        }
        if (form.elements['image_reference[]']?.length) {
            form.elements['image_reference[]'].forEach(element => {
                element.value = '';
            });
        }

        // Restore essential hidden values
        const chatIdInput = form.querySelector('#chat_id');
        if (chatIdInput && chatId) chatIdInput.value = chatId;
        const chatTypeInput = form.querySelector('#chatType') || form.querySelector('[name="chatType"]');
        if (chatTypeInput && chatType) chatTypeInput.value = chatType;

        // Clear the reimagine hidden fields (they should stay empty after reset, but be explicit)
        const reimagineImageInput = form.querySelector('#reimagine_image_url');
        if (reimagineImageInput) reimagineImageInput.value = '';
        const reimaginePromptInput = form.querySelector('#reimagine_prompt');
        if (reimaginePromptInput) reimaginePromptInput.value = '';

        // Clear any Alpine state for image input helpers
        const imageInputHelpers = form.querySelectorAll('[x-data*="ImageInputHelper"], [x-data*="imageInput"]');
        imageInputHelpers.forEach(helper => {
            const alpineData = Alpine.$data(helper);
            if (alpineData) {
                if (alpineData.uploadingImages) alpineData.uploadingImages = [];
                if (alpineData.storedFiles) alpineData.storedFiles = [];
                if (alpineData.files) alpineData.files = [];
                if (alpineData.previewUrl) alpineData.previewUrl = null;
                if (alpineData.selectedFile) alpineData.selectedFile = null;
            }
        });

        // Clear the main form component's formValues
        const formComponent = form.querySelector('[x-data*="aiImageProChatGeneratorForm"]') || form;
        if (formComponent) {
            const alpineData = Alpine.$data(formComponent);
            if (alpineData && alpineData.formValues) {
                // Only clear prompt, keep model settings
                if (alpineData.formValues.prompt !== undefined) {
                    alpineData.formValues.prompt = '';
                }
            }
        }

        // Dispatch event for any other listeners
        window.dispatchEvent(new CustomEvent('clear-image-inputs'));

        // Clear any file name displays
        const fileNameDisplays = form.querySelectorAll('.file-name');
        fileNameDisplays.forEach(display => {
            // Reset to original text if it had default content
            if (!display.querySelector('template')) {
                display.textContent = '';
            }
        });

        // Display user uploaded images in chat (check for image_reference or image_reference[])
        const imageFiles = formData.getAll('image_reference[]').concat(formData.getAll('image_reference'));

        if (imageFiles.length) {
            const chatUserImageBubbleTemplate = document.querySelector('#chat_user_image_bubble');
            const processedFiles = new Set();

            if (chatUserImageBubbleTemplate) {
                const bubbleEl = chatUserImageBubbleTemplate.content.cloneNode(true).firstElementChild;
                const linkTemplate = bubbleEl.querySelector('a');
                let isFirstImage = true;

                imageFiles.forEach(file => {
                    if (file instanceof File && file.type.startsWith('image/')) {
                        // Filter duplicates by file name + size
                        const fileKey = `${file.name}-${file.size}`;
                        if (processedFiles.has(fileKey)) return;
                        processedFiles.add(fileKey);

                        const imageUrl = URL.createObjectURL(file);

                        if (isFirstImage) {
                            // Use the existing link element for the first image
                            linkTemplate.href = imageUrl;
                            linkTemplate.querySelector('.img-content').src = imageUrl;
                            isFirstImage = false;
                        } else {
                            // Clone the link element for additional images
                            const newLink = linkTemplate.cloneNode(true);
                            newLink.href = imageUrl;
                            newLink.querySelector('.img-content').src = imageUrl;
                            bubbleEl.appendChild(newLink);
                        }
                    }
                });

                // Only insert if we have at least one image
                if (!isFirstImage) {
                    responseObj.bubbleEl?.insertAdjacentElement('beforebegin', bubbleEl);

                    if (typeof refreshFsLightbox === 'function') {
                        refreshFsLightbox();
                    }
                }

                setTimeout(() => {
                    if ('scrollConversationArea' in window) {
                        scrollConversationArea({
                            smooth: true
                        });
                    }
                }, 100);
            }
        }
        const throttledOnAiResponse = _.throttle(onAiResponse, 100);
        const abortController = new AbortController();
        responseObj.responseStreaming = true;
        responseObj._imageStreamDoneHandled = false;

        const handleImageChatStreamDone = (streamResponseObj) => {
            if (!streamResponseObj || streamResponseObj._imageStreamDoneHandled) {
                return;
            }

            streamResponseObj._imageStreamDoneHandled = true;

            messages.push({
                role: 'assistant',
                content: getAiResponseString({ responseObj: streamResponseObj }),
            });

            if (messages.length >= 6) {
                messages.splice(1, 2);
            }

            const activeChatId = document.querySelector('#chat_id')?.value;
            if (activeChatId && typeof tryApplyChatTitleFromStreamResponse === 'function') {
                tryApplyChatTitleFromStreamResponse(activeChatId, streamResponseObj);
            }

            if (streamResponseObj.responseId && typeof changeChatTitle === 'function') {
                setTimeout(() => changeChatTitle(streamResponseObj.responseId), 400);
            }

            finishImageChatStreamResponse(streamResponseObj);
            throttledOnAiResponse(streamResponseObj);

            const chatsV2Store = Alpine.store('chatsV2');
            if (chatsV2Store?.ensurePollingForResponse) {
                chatsV2Store.ensurePollingForResponse(streamResponseObj);
            }

            if (typeof aiResponses !== 'undefined' && aiResponses.length > 0
                && aiResponses[aiResponses.length - 1] === streamResponseObj) {
                window.removeEventListener('beforeunload', onBeforePageUnload);
            }
        };

        // Track received events to prevent duplicates
        let receivedMessageId = false;
        let receivedFunctionCall = false;
        let receivedImageRecord = false;
        let processedRecordIds = new Set();

        if (category?.id) {
            formData.append('category_id', category?.id);
        };

        formData.append('template_type', type);

        responseObj.abortController = abortController;
        responseObj.request = {
            ...responseObj.request ?? {},
            formData
        };

        fetchEventSource('/dashboard/user/generator/generate-stream', {
            openWhenHidden: true,
            method: 'POST',
            headers: {
                'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content'),
            },
            body: formData,
            signal: responseObj.abortController.signal,

            onmessage: async e => {
                const txt = e.data;

                // Determine event type from the event field
                let eventType = 'data'; // default
                if (e.event) {
                    if (e.event === 'message') eventType = 'message';
                    else if (e.event === 'title') eventType = 'title';
                    else if (e.event === 'stop') eventType = 'stop';
                    else if (e.event === 'function_call') eventType = 'function_call';
                    else if (e.event === 'image_record') eventType = 'image_record';
                }

                // Handle message ID event (only once)
                if (eventType === 'message' && !receivedMessageId) {
                    receivedMessageId = true;
                    const responseId = txt;
                    responseObj.responseId = responseId;
                    responseObj.bubbleEl?.setAttribute('data-message-id', responseId);
                    responseObj.acceptButtonEl?.setAttribute('data-message-id', responseId);
                    responseObj.regenerateButtonEl?.setAttribute('data-message-id', responseId);
                    return;
                }

                if (eventType === 'title') {
                    try {
                        const titleData = JSON.parse(txt);
                        if (titleData.title && titleData.chat_id) {
                            applyStreamedChatTitle(titleData.chat_id, titleData.title);
                            stripTitleFromBubble(responseObj);
                            throttledOnAiResponse(responseObj);
                        }
                    } catch (err) {}
                    return;
                }

                // Handle function_call event (only once)
                if (eventType === 'function_call' && !receivedFunctionCall) {
                    receivedFunctionCall = true;
                    const functionName = txt;

                    if (functionName === 'generate_edit_image') {
                        const chatsV2Store = Alpine.store('chatsV2');
                        if (chatsV2Store?.handleImageGenerationStarted) {
                            chatsV2Store.handleImageGenerationStarted(responseObj);
                        }
                        responseObj.pendingImageGeneration = true;
                    }
                    return; // CRITICAL: Don't add to response
                }

                // Handle image_record event (only once per record ID)
                if (eventType === 'image_record') {
                    const recordId = parseInt(txt);

                    if (!recordId || isNaN(recordId)) {
                        console.error('Invalid record ID received:', txt);
                        return;
                    }

                    // Check if this record ID has already been processed
                    if (processedRecordIds.has(recordId)) {
                        console.log(`Record ID ${recordId} already processed, ignoring duplicate`);
                        return;
                    }

                    // Mark as processed
                    processedRecordIds.add(recordId);
                    receivedImageRecord = true;

                    responseObj.pendingImageRecordId = recordId;
                    responseObj.bubbleEl?.setAttribute('data-pending-image-record-id', String(recordId));

                    const chatsV2Store = Alpine.store('chatsV2');
                    if (chatsV2Store?.handleImageRecordReceived) {
                        chatsV2Store.handleImageRecordReceived(recordId, responseObj);
                    }

                    const chatFormEl = document.querySelector('#chatImageProForm [x-data*="aiImageProChatGeneratorForm"]');
                    const chatFormAlpine = chatFormEl ? Alpine.$data(chatFormEl) : null;
                    if (chatFormAlpine?.applyOptimisticCreditDeduction) {
                        chatFormAlpine.applyOptimisticCreditDeduction();
                    }

                    return; // CRITICAL: Don't add to response
                }

                const isDoneSignal = txt === '[DONE]' || eventType === 'stop';

                if (isDoneSignal) {
                    handleImageChatStreamDone(responseObj);
                    return;
                }

                // Handle regular data events (actual content)
                if (txt == null) {
                    return;
                }

                // Only add to response if:
                // 1. We've received the message ID
                // 2. It's actual content (data event)
                // 3. It's not empty
                if (receivedMessageId && eventType === 'data' && txt.trim()) {
                    responseObj.response.push(txt);
                    throttledOnAiResponse(responseObj);
                }
            },

            onclose() {
                if (!responseObj._imageStreamDoneHandled) {
                    handleImageChatStreamDone(responseObj);
                }
            },

            onerror: err => {
                console.error('Stream error:', err);
                window.removeEventListener('beforeunload', onBeforePageUnload);

                finishImageChatStreamResponse(responseObj);
                responseObj.response.push(`Error: ${err.message}`);

                throttledOnAiResponse(responseObj);

                throw err;
            },
        });
    }
</script>
