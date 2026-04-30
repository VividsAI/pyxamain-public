<script>
    function sendGptImage15GeneratorForm() {
        const ev = window.event;
        if (ev) {
            ev.preventDefault();
            ev.stopPropagation();
        }

        const quality = (document.getElementById('gpt_image_15_quality') && document.getElementById('gpt_image_15_quality').value) || 'medium';
        const generator = 'gpt-image-1.5/' + quality;
        const submitBtnId = 'gpt_image_15_generator_button';
        const promptId = 'description_gpt_image_15';
        const aspectId = 'gpt_image_15_aspect_ratio';
        const fileInputId = 'gpt_image_15_img_src';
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
        formData.append('description_gpt_image_15', document.getElementById(promptId)?.value || '');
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
        formData.append('negative_prompt', '');
        formData.append('style_preset', '');
        formData.append('sampler', '');
        formData.append('clip_guidance_preset', '');
        formData.append('image_resolution', '1x1');
        formData.append('gpt_image_15_aspect_ratio', document.getElementById(aspectId)?.value || '1:1');

        const fileInput = document.getElementById(fileInputId);
        const files = fileInput?.files ? Array.from(fileInput.files) : [];
        if (files.length === 0) {
            toastr.error('{{ __("At least one input image is required for GPT Image 1.5 image-to-image.") }}');
            submitBtn.disabled = false;
            submitBtn.innerHTML = '{{ __("Generate") }}';
            Alpine.store('appLoadingIndicator').hide();
            return false;
        }
        if (files.length > 8) {
            toastr.error('{{ __("Maximum 8 images allowed") }}');
            submitBtn.disabled = false;
            submitBtn.innerHTML = '{{ __("Generate") }}';
            Alpine.store('appLoadingIndicator').hide();
            return false;
        }
        files.forEach(function(file) {
            formData.append('image_input[]', file);
        });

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
                    node.querySelector('.image-result').setAttribute('data-generator', 'gi');
                    node.querySelector('.lqd-image-result-img').setAttribute('src', image.output || '');
                    node.querySelector('.lqd-image-result-img').setAttribute('id', image.img_id || ('img-GI-' + image.id));
                    node.querySelector('.lqd-image-result-type').innerHTML = 'GPT Image';
                    node.querySelector('.lqd-image-result-view').setAttribute('data-payload', JSON.stringify(image));
                    node.querySelector('.lqd-image-result-view').setAttribute('id', (image.img_id || ('img-GI-' + image.id)) + '-payload');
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

   
    function handleGptImage15FileSelect(inputId) {
        var input = document.getElementById(inputId);
        var container = document.getElementById(inputId + '_selected_files');
        if (!input || !container) return;
        if (input.files && input.files.length > 0) {
            var files = Array.from(input.files);
            if (files.length > 8) {
                if (typeof toastr !== 'undefined') toastr.error('{{ __("Maximum 8 images allowed.") }}');
                input.value = '';
                container.textContent = '';
                return;
            }
            container.textContent = files.length === 1
                ? ('{{ __("Selected") }}: ' + files[0].name)
                : ('{{ __("Selected") }}: ' + files.length + ' {{ __("images") }}');
        } else {
            container.textContent = '';
        }
    }

   
</script>
