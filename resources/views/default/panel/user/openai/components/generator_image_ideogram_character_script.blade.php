<script>
    function appendIdeogramCharacterImageNode(image, imageContainer, imageResultTemplateOrEl, server) {
        if (!imageContainer) return;
        var templateEl = (imageResultTemplateOrEl && imageResultTemplateOrEl.content) ? imageResultTemplateOrEl : document.querySelector('#image_result');
        if (!templateEl) return;
        var content = templateEl.content || templateEl;
        const node = content.cloneNode(true);
        const deleteUrl = server + '/dashboard/user/openai/documents/delete/image/' + (image.slug || '');
        node.querySelector('.image-result').setAttribute('data-id', image.id);
        if (image.status !== 'IN_QUEUE') node.querySelector('.image-result').classList.remove('lqd-is-loading');
        node.querySelector('.image-result').setAttribute('data-generator', 'ichar');
        node.querySelector('.lqd-image-result-img').setAttribute('src', image.output_url || image.output || image.img || '');
        node.querySelector('.lqd-image-result-img').setAttribute('id', image.imgId || image.img_id || ('img-ICHAR-' + image.id));
        node.querySelector('.lqd-image-result-type').innerHTML = 'Ideogram Character';
        node.querySelector('.lqd-image-result-view').setAttribute('data-payload', JSON.stringify(image));
        node.querySelector('.lqd-image-result-view').setAttribute('id', image.payloadId || (image.imgId || image.img_id || ('img-ICHAR-' + image.id)) + '-payload');
        node.querySelector('.lqd-image-result-delete').setAttribute('href', deleteUrl);
        const downloadBtn = node.querySelector('.lqd-image-result-download');
        if (downloadBtn) {
            const imageUrl = image.output_url || image.output || image.img || '';
            const imageSlug = image.slug || 'image';
            downloadBtn.setAttribute('href', '#');
            downloadBtn.onclick = function(e) {
                e.preventDefault();
                if (imageUrl && typeof downloadImage === 'function') downloadImage(imageUrl, imageSlug);
            };
        }
        const editBtn = node.querySelector('.lqd-image-result-edit');
        if (editBtn) editBtn.setAttribute('href', server + '/dashboard/user/advanced-image?image_id=' + image.id);
        node.querySelector('.lqd-image-result-title').setAttribute('title', image.input || '');
        node.querySelector('.lqd-image-result-title').innerText = (image.input || '').substring(0, 30);
        imageContainer.insertBefore(node, imageContainer.firstChild);
    }

    function handleIdeogramCharacterReferenceSelect(input) {
        const el = document.getElementById('ideogram_character_reference_selected_files');
        if (!el) return;
        const files = input.files || [];
        const names = Array.from(files).slice(0, 5).map(f => f.name).join(', ');
        el.textContent = names ? (files.length > 5 ? names + ' (first 5 used)' : names) : '';
    }

    function dropHandlerIdeogramCharacter(ev) {
        ev.preventDefault();
        ev.stopPropagation();
        const input = document.getElementById('ideogram_character_reference_images');
        if (!input || !ev.dataTransfer?.files?.length) return;
        input.files = ev.dataTransfer.files;
        handleIdeogramCharacterReferenceSelect(input);
    }

    function sendIdeogramCharacterGeneratorForm() {
        const ev = window.event;
        if (ev) {
            ev.preventDefault();
            ev.stopPropagation();
        }

        const renderingSpeed = (document.getElementById('ideogram_character_rendering_speed') && document.getElementById('ideogram_character_rendering_speed').value) || 'BALANCED';
        const numImages = (document.getElementById('ideogram_character_num_images') && document.getElementById('ideogram_character_num_images').value) || '1';
        const generator = 'ideogram/character/' + renderingSpeed.toLowerCase() + '/' + numImages;
        const submitBtnId = 'ideogram_character_generator_button';
        const promptId = 'description_ideogram_character';
        const refInputId = 'ideogram_character_reference_images';
        const submitBtn = document.getElementById(submitBtnId);

        if (!submitBtn) return false;

        const refInput = document.getElementById(refInputId);
        if (!refInput || !refInput.files || refInput.files.length === 0) {
            toastr.error('{{ __("At least one reference image is required.") }}');
            return false;
        }

        submitBtn.disabled = true;
        submitBtn.innerHTML = typeof magicai_localize !== 'undefined' ? magicai_localize.please_wait : '{{ __("Please wait...") }}';
        Alpine.store('appLoadingIndicator').show();
        submitBtn.classList.add('lqd-form-submitting');

        const formData = new FormData();
        formData.append('post_type', '{{ $openai->slug }}');
        formData.append('openai_id', {{ $openai->id }});
        formData.append('custom_template', {{ $openai->custom_template }});
        formData.append('description', document.getElementById(promptId)?.value || '');
        formData.append('description_ideogram_character', document.getElementById(promptId)?.value || '');
        formData.append('model', generator);
        formData.append('image_number_of_images', 1);
        formData.append('image_generator', generator);
        formData.append('image_mood', '');
        formData.append('size', '');
        formData.append('image_style', '');
        formData.append('image_lighting', '');
        formData.append('quality', '');
        formData.append('type', '');
        formData.append('stable_description', '');
        formData.append('ideogram_character_rendering_speed', renderingSpeed);
        formData.append('ideogram_character_num_images', numImages);
        formData.append('ideogram_character_style', document.getElementById('ideogram_character_style')?.value || 'AUTO');
        formData.append('ideogram_character_image_size', document.getElementById('ideogram_character_image_size')?.value || 'square_hd');
        formData.append('ideogram_character_seed', document.getElementById('ideogram_character_seed')?.value || '');
        formData.append('ideogram_character_expand_prompt', (document.getElementById('ideogram_character_expand_prompt') && document.getElementById('ideogram_character_expand_prompt').checked) ? '1' : '0');
        formData.append('ideogram_character_negative_prompt', document.getElementById('ideogram_character_negative_prompt')?.value || '');
        formData.append('negative_prompt', '');
        formData.append('style_preset', '');
        formData.append('sampler', '');
        formData.append('clip_guidance_preset', '');
        formData.append('image_resolution', '1x1');

        const files = refInput.files;
        for (let i = 0; i < Math.min(files.length, 5); i++) {
            formData.append('ideogram_character_reference_images[]', files[i]);
        }

        $.ajax({
            type: 'post',
            headers: { 'X-CSRF-TOKEN': "{{ csrf_token() }}" },
            url: '/dashboard/user/openai/generate',
            data: formData,
            contentType: false,
            processData: false,
            success: function(res) {
                if (res.status !== 'success' && res.message) {
                    submitBtn.disabled = false;
                    submitBtn.innerHTML = '{{ __("Generate") }}';
                    toastr.error(res.message);
                    if (typeof hideLoadingIndicators === 'function') hideLoadingIndicators();
                    Alpine.store('appLoadingIndicator').hide();
                    return;
                }
                if (res.image_credits !== undefined) {
                    window.dispatchEvent(new CustomEvent('image-credits-updated', { detail: { image_credits: res.image_credits } }));
                }
                toastr.success(res.image_storage ? '{{ __("Image generated successfully.") }}' : '{{ __("Generated successfully!") }}');
                submitBtn.disabled = false;
                submitBtn.innerHTML = '{{ __("Generate") }}';
                Alpine.store('appLoadingIndicator').hide();

                const images = res.images || [];
                const imageContainer = document.querySelector('.image-results');
                const imageResultTemplate = document.querySelector('#image_result')?.content?.cloneNode(true);
                if (!imageContainer || !imageResultTemplate) return;

                const currenturl = window.location.href;
                const server = currenturl.split('/').slice(0, 3).join('/');

                images.forEach(function(image) {
                    appendIdeogramCharacterImageNode(image, imageContainer, imageResultTemplate, server);
                });
                if (typeof hideLoadingIndicators === 'function') hideLoadingIndicators();
                if (typeof refreshFsLightbox === 'function') refreshFsLightbox();
            },
            error: function(data) {
                submitBtn.disabled = false;
                submitBtn.innerHTML = '{{ __("Generate") }}';
                Alpine.store('appLoadingIndicator').hide();
                const msg = data.responseJSON?.message || (data.responseJSON?.errors && Object.values(data.responseJSON.errors).flat())[0] || '{{ __("Request failed") }}';
                toastr.error(msg);
                if (typeof hideLoadingIndicators === 'function') hideLoadingIndicators();
                return false;
            }
        });
        return false;
    }


</script>
