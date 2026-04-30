<script>
    function sendIdeogramV3GeneratorForm() {
        const ev = window.event;
        if (ev) {
            ev.preventDefault();
            ev.stopPropagation();
        }

        const renderingSpeed = (document.getElementById('ideogram_v3_rendering_speed') && document.getElementById('ideogram_v3_rendering_speed').value) || 'BALANCED';
        const generator = 'ideogram/v3-text-to-image/' + renderingSpeed;
        const submitBtnId = 'ideogram_v3_generator_button';
        const promptId = 'description_ideogram_v3';
        const negativePromptId = 'ideogram_v3_negative_prompt';
        const imageSizeId = 'ideogram_v3_image_size';
        const styleId = 'ideogram_v3_style';
        const seedId = 'ideogram_v3_seed';
        const expandPromptId = 'ideogram_v3_expand_prompt';
        const submitBtn = document.getElementById(submitBtnId);

        if (!submitBtn) return false;

        submitBtn.disabled = true;
        submitBtn.innerHTML = typeof magicai_localize !== 'undefined' ? magicai_localize.please_wait : '{{ __("Please wait...") }}';

        Alpine.store('appLoadingIndicator').show();
        submitBtn.classList.add('lqd-form-submitting');
        submitBtn.disabled = true;

        const formData = new FormData();
        formData.append('post_type', '{{ $openai->slug }}');
        formData.append('openai_id', {{ $openai->id }});
        formData.append('custom_template', {{ $openai->custom_template }});
        formData.append('description', document.getElementById(promptId)?.value || '');
        formData.append('description_ideogram_v3', document.getElementById(promptId)?.value || '');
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
        formData.append('ideogram_v3_negative_prompt', document.getElementById(negativePromptId)?.value || '');
        formData.append('ideogram_v3_image_size', document.getElementById(imageSizeId)?.value || 'square');
        formData.append('ideogram_v3_style', document.getElementById(styleId)?.value || 'AUTO');
        formData.append('ideogram_v3_seed', document.getElementById(seedId)?.value || '');
        formData.append('ideogram_v3_expand_prompt', (document.getElementById(expandPromptId) && document.getElementById(expandPromptId).checked) ? '1' : '0');
        formData.append('negative_prompt', document.getElementById(negativePromptId)?.value || '');
        formData.append('style_preset', '');
        formData.append('sampler', '');
        formData.append('clip_guidance_preset', '');
        formData.append('image_resolution', '1x1');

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
                    const node = imageResultTemplate.cloneNode(true);
                    const deleteUrl = server + '/dashboard/user/openai/documents/delete/image/' + (image.slug || '');
                    node.querySelector('.image-result').setAttribute('data-id', image.id);
                    if (image.status !== 'IN_QUEUE') node.querySelector('.image-result').classList.remove('lqd-is-loading');
                    node.querySelector('.image-result').setAttribute('data-generator', 'iv3');
                    node.querySelector('.lqd-image-result-img').setAttribute('src', image.output || '');
                    node.querySelector('.lqd-image-result-img').setAttribute('id', image.img_id || ('img-IV3-' + image.id));
                    node.querySelector('.lqd-image-result-type').innerHTML = 'Ideogram V3';
                    node.querySelector('.lqd-image-result-view').setAttribute('data-payload', JSON.stringify(image));
                    node.querySelector('.lqd-image-result-view').setAttribute('id', (image.img_id || ('img-IV3-' + image.id)) + '-payload');
                    node.querySelector('.lqd-image-result-delete').setAttribute('href', deleteUrl);
                    const downloadBtn = node.querySelector('.lqd-image-result-download');
                    if (downloadBtn) {
                        const imageUrl = image.output_url || image.output || '';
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
                });
                if (typeof hideLoadingIndicators === 'function') hideLoadingIndicators();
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
