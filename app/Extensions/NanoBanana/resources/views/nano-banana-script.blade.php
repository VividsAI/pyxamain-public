<script>
    function sendNanoBananaGeneratorForm(ev) {
        ev?.preventDefault();
        ev?.stopPropagation();

        const submitBtn = document.getElementById("nano_banana_generator_button");

        document.getElementById("nano_banana_generator_button").disabled = true;
        document.getElementById("nano_banana_generator_button").innerHTML = magicai_localize.please_wait;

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
        formData.append('description', $("#nano_banana_img2img_description").val());
        formData.append('model', '{{ setting('fal_ai_default_model', 'nano-banana') }}');
        formData.append('image_number_of_images', 1);
        formData.append('image_generator', 'nano-banana');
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
        
        // nano-banana parameters
        formData.append('description_nano_banana', $('#nano_banana_img2img_description').val());
        formData.append('output_format', $('#nano_banana_img2img_output_format').val() || 'png');
        formData.append('image_size', $('#nano_banana_img2img_image_size').val() || 'auto');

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
					document.getElementById("nano_banana_generator_button").disabled = false;
					document.getElementById("nano_banana_generator_button").innerHTML = "Regenerate";

					toastr.error(res.message);
                    hideLoadingIndicators();
                    return;
                }

                if (res.image_credits !== undefined) {
                    window.dispatchEvent(new CustomEvent('image-credits-updated', { detail: { image_credits: res.image_credits } }));
                }

                // Log success response for nano-banana
                console.log('Nano Banana Success Response:', res);
                console.log('Nano Banana Response Data:', JSON.stringify(res, null, 2));

//show successful message
                @if ($openai->type == 'image')
                toastr.success(`Image Generated Successfully in ${res.image_storage}`);
                @elseif ($openai->type == 'video')
                    resultVideoId = res.id;
                @else
                toastr.success("{{ __('Generated Successfully!') }}");
                @endif

                document.getElementById("nano_banana_generator_button").disabled = false;
                document.getElementById("nano_banana_generator_button").innerHTML = "Regenerate";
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
                document.getElementById("nano_banana_generator_button").disabled = false;
                document.getElementById("nano_banana_generator_button").innerHTML = "Regenerate";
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

		return false;
    }


 

    function dropHandler(ev, id) {
        ev.preventDefault();
        const input = $('#' + id)[0];
        if (input) {
            input.files = ev.dataTransfer.files;
            const fileName = ev.dataTransfer.files[0]?.name || '';
            $('#' + id).closest('label').find(".file-name").text(fileName);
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
</script>
