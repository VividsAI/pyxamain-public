<script>
    function sendNanoBananaProGeneratorForm(ev) {
        ev?.preventDefault();
        ev?.stopPropagation();

        const submitBtn = document.getElementById("nano_banana_pro_generator_button");

        document.getElementById("nano_banana_pro_generator_button").disabled = true;
        document.getElementById("nano_banana_pro_generator_button").innerHTML = magicai_localize.please_wait;

        Alpine.store('appLoadingIndicator').show();
        submitBtn.classList.add('lqd-form-submitting');
        submitBtn.disabled = true;

        @if ($openai->type == 'image')
        var imageGenerator = document.querySelector('[data-generator-name][data-active=true]')?.getAttribute(
            'data-generator-name');
        @endif
        var formData = new FormData();
        formData.append('post_type', '{{ $openai->slug }}');
        formData.append('openai_id', {{ $openai->id }});
        formData.append('custom_template', {{ $openai->custom_template }});
        formData.append('description', $("#description_nano_banana_pro").val());
        formData.append('model', 'nano-banana-pro');
        formData.append('image_number_of_images', 1);
        formData.append('image_generator', 'nano-banana-pro');
        formData.append('image_mood', null);
        formData.append('size', null);
        formData.append('image_style', null);
        formData.append('image_lighting', null);
        formData.append('quality', null);
        formData.append('type', null);
        formData.append('stable_description', null);
        formData.append('negative_prompt', null);
        formData.append('style_preset', null);
        formData.append('sampler', null);
        formData.append('clip_guidance_preset', null);
        formData.append('image_resolution', '1x1');
        
        // Check if optional image files are provided (up to 8)
        const img2imgInput = document.getElementById('nano_banana_pro_img2img_src');
        const img2imgFiles = img2imgInput?.files ? Array.from(img2imgInput.files) : [];
        
        // Validate file count (max 8)
        if (img2imgFiles.length > 8) {
            toastr.error('{{ __("Maximum 8 images allowed") }}');
            document.getElementById("nano_banana_pro_generator_button").disabled = false;
            document.getElementById("nano_banana_pro_generator_button").innerHTML = "{{ __('Generate') }}";
            Alpine.store('appLoadingIndicator').hide();
            hideLoadingIndicators();
            return false;
        }
        
        // Get parameters - use single set of fields
        formData.set('description_nano_banana_pro', $('#description_nano_banana_pro').val());
        formData.set('aspect_ratio', $('#nano_banana_pro_aspect_ratio').val() || 'auto');
        formData.set('resolution', $('#nano_banana_pro_resolution').val() || '1K');
        formData.set('output_format', $('#nano_banana_pro_output_format').val() || 'png');
        
        // Function to send the main request
        function sendMainRequest() {
            // Ensure description is set correctly
            const description = $('#description_nano_banana_pro').val();
            formData.set('description', description);
            formData.set('description_nano_banana_pro', description);
            $.ajax({
            type: "post",
            headers: {
                'X-CSRF-TOKEN': "{{ csrf_token() }}",
            },
            url: "/dashboard/user/openai/generate",
            data: formData,
            contentType: false,
            processData: false,
            success: function(res) {

                if (res.status !== 'success' && (res.message)) {
					document.getElementById("nano_banana_pro_generator_button").disabled = false;
					document.getElementById("nano_banana_pro_generator_button").innerHTML = "Regenerate";

					toastr.error(res.message);
                    hideLoadingIndicators();
                    return;
                }

                if (res.image_credits !== undefined) {
                    window.dispatchEvent(new CustomEvent('image-credits-updated', { detail: { image_credits: res.image_credits } }));
                }

//show successful message
                @if ($openai->type == 'image')
                toastr.success(`Image Generated Successfully in ${res.image_storage}`);
                @elseif ($openai->type == 'video')
                    resultVideoId = res.id;
                @else
                toastr.success("{{ __('Generated Successfully!') }}");
                @endif

                document.getElementById("nano_banana_pro_generator_button").disabled = false;
                document.getElementById("nano_banana_pro_generator_button").innerHTML = "Regenerate";
                Alpine.store('appLoadingIndicator').hide();

                setTimeout(function() {
                    @if ($openai->type == 'image')

                    const images = res.images;
                    const currenturl = window.location.href;
                    const server = currenturl.split('/')[0];
                    const imageContainer = document.querySelector('.image-results');
                    const imageResultTemplate = document.querySelector('#image_result').content
                        .cloneNode(true);

                    images.forEach((image) => {
                        const delete_url =
                            `${server}/dashboard/user/openai/documents/delete/image/${image.slug}`;

                        imageResultTemplate.querySelector('.image-result').setAttribute('data-id', image.id);
                        if (image.status !== 'IN_QUEUE') imageResultTemplate.querySelector('.image-result').classList.remove('lqd-is-loading');
                        imageResultTemplate.querySelector('.image-result').setAttribute(
                            'data-generator', 'nb');
                        imageResultTemplate.querySelector('.lqd-image-result-img')
                            .setAttribute('src', image.output);
                        imageResultTemplate.querySelector('.lqd-image-result-img')
                            .setAttribute('id', image.img_id);
                        imageResultTemplate.querySelector('.lqd-image-result-type')
                            .innerHTML = 'NB';
                        imageResultTemplate.querySelector('.lqd-image-result-view')
                            .setAttribute('data-payload', JSON.stringify(image));

                        imageResultTemplate.querySelector('.lqd-image-result-view')
                            .setAttribute('id', image.img_id + '-payload');

                        imageResultTemplate.querySelector('.lqd-image-result-delete')
                            .setAttribute('href', delete_url);
                        
                        // Set up download button with proper onclick handler
                        const downloadBtn = imageResultTemplate.querySelector('.lqd-image-result-download');
                        if (downloadBtn) {
                            // Prioritize output_url (cloud storage) over output (local path)
                            const imageUrl = image.output_url || image.output || '';
                            const imageSlug = image.slug || 'image';
                            
                            downloadBtn.setAttribute('href', '#');
                            downloadBtn.setAttribute('id', image.img_id + '-download');
                            downloadBtn.onclick = function(e) {
                                e.preventDefault();
                                if (imageUrl && typeof downloadImage === 'function') {
                                    downloadImage(imageUrl, imageSlug);
                                }
                            };
                        }

                        const editButton = imageResultTemplate.querySelector('.lqd-image-result-edit');
                        if (editButton) {
                            editButton.setAttribute('href', `${server}/dashboard/user/advanced-image?image_id=${image.id}`);
                        }

                        imageResultTemplate.querySelector('.lqd-image-result-title')
                            .setAttribute('title', image.input);
                        imageResultTemplate.querySelector('.lqd-image-result-title')
                            .innerText = image.input;
                        imageContainer.insertBefore(imageResultTemplate, imageContainer
                            .firstChild);

                    })
                    @if ($openai->type != 'image')
                    refreshFsLightbox();
                    @endif
                            @elseif ($openai->type == 'video')
                        sourceImgUrl = res.sourceUrl;
                    intervalId = setInterval(checkVideoDone, 10000);
                    @elseif ($openai->type == 'audio' || $openai->type == 'isolator')
                    $("#generator_sidebar_table").html(res?.data?.html2 || res.html2);
                    var audioElements = document.querySelectorAll('.data-audio');
                    if (audioElements.length) {
                        audioElements.forEach(generateWaveForm);
                    }
                    @else
                    if ($("#code-output").length) {
                        $("#workbook_textarea").html(res.data.html2);
                        const codeLang = document.querySelector('#code_lang');
                        const codePre = document.querySelector('#code-pre');
                        const codeOutput = codePre?.querySelector('#code-output');

                        if (codeOutput) {
                            let codeOutputText = codeOutput.textContent;
                            const codeBlocks = codeOutputText.match(/```[A-Za-z_]*\n[\s\S]+?```/g);
                            if (codeBlocks) {
                                codeBlocks.forEach((block) => {
                                    const language = block.match(/```([A-Za-z_]*)/)[1];
                                    const code = block.replace(/```[A-Za-z_]*\n/, '').replace(/```/, '').replace(/&/g, '&amp;').replace(/</g,
                                        '&lt;').replace(/>/g, '&gt;').replace(
                                        /"/g, '&quot;').replace(/'/g, '&#039;');
                                    const wrappedCode = `<pre><code class="language-${language}">${code}</code></pre>`;
                                    codeOutputText = codeOutputText.replace(block, wrappedCode);
                                });
                            }

                            codePre.innerHTML = codeOutputText;

                            codePre.querySelectorAll('pre').forEach(pre => {
                                pre.classList.add(`language-${codeLang && codeLang.value !== '' ? codeLang.value : 'javascript'}`);
                            })

                            // saving for copy
                            window.codeRaw = codeOutput.innerText;

                            codePre.querySelectorAll('code').forEach(block => {
                                Prism.highlightElement(block);
                            });
                        };
                    } else {
                        tinymce.activeEditor.destroy();
                        if (res.data) {
                                $("#generator_sidebar_table").html(res.data.html2 ?? res.data.html);
                            } else {
                                $("#generator_sidebar_table").html(res.html2 ?? res.html);
                            }
                        getResult();
                    }
                    @endif
                    @if ($openai->type != 'video')
                    hideLoadingIndicators();
                    @endif
                    @if ($openai->type != 'image')
                    refreshFsLightbox();
                    @endif
                }, 750);
            },
            error: function(data) {
                document.getElementById("nano_banana_pro_generator_button").disabled = false;
                document.getElementById("nano_banana_pro_generator_button").innerHTML = "Regenerate";
                Alpine.store('appLoadingIndicator').hide();
                document.querySelector('#workbook_regenerate')?.classList?.add('hidden');
                if (data.responseJSON.errors) {
                    $.each(data.responseJSON.errors, function(index, value) {
                        toastr.error(value);
                    });
                } else if (data.responseJSON.message) {
                    toastr.error(data.responseJSON.message);
                }

				return false;
            }
        });
        }
        
        // Handle optional image uploads - if images are provided, upload them first
        if (img2imgFiles.length > 0) {
            // Convert all files to base64 and upload in a single request
            const base64Promises = img2imgFiles.map(file => {
                return new Promise((resolve, reject) => {
                    const reader = new FileReader();
                    reader.onload = function(e) {
                        // Get base64 string (remove data:image/...;base64, prefix)
                        const base64 = e.target.result;
                        resolve(base64);
                    };
                    reader.onerror = reject;
                    reader.readAsDataURL(file);
                });
            });
            
            // Wait for all files to be converted to base64
            Promise.all(base64Promises).then(base64Images => {
                // Send all images in a single request
                $.ajax({
                    type: "post",
                    headers: {
                        'X-CSRF-TOKEN': "{{ csrf_token() }}",
                    },
                    url: "{{ route('upload.images') }}",
                    data: {
                        images: base64Images
                    },
                    success: function(uploadResponse) {
                        // The response should have 'path' property as an array
                        const imagePaths = uploadResponse.path || uploadResponse.paths || [];
                        if (Array.isArray(imagePaths) && imagePaths.length > 0) {
                            // Convert all paths to absolute URLs and add to formData
                            imagePaths.forEach(imagePath => {
                                const absoluteUrl = imagePath.startsWith('http') ? imagePath : (imagePath.startsWith('/') ? window.location.origin + imagePath : window.location.origin + '/' + imagePath);
                                formData.append('image_input[]', absoluteUrl);
                            });
                            console.log('Nano Banana Pro - All images uploaded, URLs:', imagePaths);
                        } else {
                            console.error('Nano Banana Pro - No image paths in upload response:', uploadResponse);
                            toastr.error('{{ __("Failed to get image URLs from upload") }}');
                            document.getElementById("nano_banana_pro_generator_button").disabled = false;
                            document.getElementById("nano_banana_pro_generator_button").innerHTML = "{{ __('Generate') }}";
                            Alpine.store('appLoadingIndicator').hide();
                            hideLoadingIndicators();
                            return false;
                        }
                        sendMainRequest();
                    },
                    error: function(xhr) {
                        const errorMsg = xhr.responseJSON?.message || '{{ __("Failed to upload images") }}';
                        toastr.error(errorMsg);
                        document.getElementById("nano_banana_pro_generator_button").disabled = false;
                        document.getElementById("nano_banana_pro_generator_button").innerHTML = "{{ __('Generate') }}";
                        Alpine.store('appLoadingIndicator').hide();
                        hideLoadingIndicators();
                    }
                });
            }).catch(error => {
                console.error('Nano Banana Pro - Error converting files to base64:', error);
                toastr.error('{{ __("Failed to process image files") }}');
                document.getElementById("nano_banana_pro_generator_button").disabled = false;
                document.getElementById("nano_banana_pro_generator_button").innerHTML = "{{ __('Generate') }}";
                Alpine.store('appLoadingIndicator').hide();
                hideLoadingIndicators();
            });
            
            return false;
        }
        
        // No images provided - send text-to-image request directly
        console.log('Nano Banana Pro - Sending text-to-image request (no images)');
        sendMainRequest();

		return false;
    }
    
    function dropHandler(ev, id) {
        ev.preventDefault();
        const input = document.getElementById(id);
        if (input && ev.dataTransfer.files.length > 0) {
            // Validate file count (max 8)
            if (ev.dataTransfer.files.length > 8) {
                toastr.error('{{ __("Maximum 8 images allowed") }}');
                return;
            }
            
            // Create a new FileList-like object
            const dataTransfer = new DataTransfer();
            for (let i = 0; i < Math.min(ev.dataTransfer.files.length, 8); i++) {
                dataTransfer.items.add(ev.dataTransfer.files[i]);
            }
            input.files = dataTransfer.files;
            
            // Update file display
            handleFileSelectMultiple(id);
        }
    }

    function dragOverHandler(ev) {
        ev.preventDefault();
    }

    function handleFileSelect(id) {
        const input = $('#' + id)[0];
        if (input && input.files && input.files.length > 0) {
            const fileName = input.files[0].name;
            $('#' + id).closest('label').find(".file-name").text(fileName);
        }
    }
    
    function handleFileSelectMultiple(id) {
        const input = document.getElementById(id);
        const baseId = id.replace('_img2img_src', '');
        const filesContainer =
            document.getElementById(baseId + '_selected_files') ||
            document.getElementById('nano_banana_pro_selected_files');
        
        if (input && input.files && input.files.length > 0) {
            const files = Array.from(input.files);
            
            // Validate file count
            if (files.length > 8) {
                toastr.error('{{ __("Maximum 8 images allowed. Please select fewer images.") }}');
                input.value = ''; // Clear selection
                filesContainer.textContent = '';
                return;
            }
            
            // Validate file sizes (30MB each)
            const maxSize = 30 * 1024 * 1024; // 30MB in bytes
            const oversizedFiles = files.filter(file => file.size > maxSize);
            if (oversizedFiles.length > 0) {
                toastr.error('{{ __("Some files exceed 30MB limit. Please select smaller files.") }}');
                input.value = ''; // Clear selection
                filesContainer.textContent = '';
                return;
            }
            
            // Display selected files
            if (files.length === 1) {
                filesContainer.textContent = `{{ __('Selected') }}: ${files[0].name}`;
            } else {
                filesContainer.textContent = `{{ __('Selected') }}: ${files.length} {{ __('images') }} - ${files.map(f => f.name).join(', ')}`;
            }
        } else {
            filesContainer.textContent = '';
        }
    }

</script>