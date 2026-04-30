<script>
    function sendNanoBanana2GeneratorForm(ev) {
        ev?.preventDefault();
        ev?.stopPropagation();

        const submitBtn = document.getElementById("nano_banana_2_generator_button");

        document.getElementById("nano_banana_2_generator_button").disabled = true;
        document.getElementById("nano_banana_2_generator_button").innerHTML = magicai_localize.please_wait;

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
        formData.append('description', $("#description_nano_banana_2").val());
        formData.append('model', 'nano-banana-2');
        formData.append('image_number_of_images', 1);
        formData.append('image_generator', 'nano-banana-2');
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
        const img2imgInput = document.getElementById('nano_banana_2_img2img_src');
        const img2imgFiles = img2imgInput?.files ? Array.from(img2imgInput.files) : [];

        // Validate file count (max 8)
        if (img2imgFiles.length > 8) {
            toastr.error('{{ __("Maximum 8 images allowed") }}');
            document.getElementById("nano_banana_2_generator_button").disabled = false;
            document.getElementById("nano_banana_2_generator_button").innerHTML = "{{ __('Generate') }}";
            Alpine.store('appLoadingIndicator').hide();
            hideLoadingIndicators();
            return false;
        }

        // Append image files
        img2imgFiles.forEach((file) => {
            formData.append('image_input[]', file);
        });

        // Get parameters
        formData.set('description_nano_banana_pro', $('#description_nano_banana_2').val());
        formData.set('aspect_ratio', $('#nano_banana_2_aspect_ratio').val() || 'auto');
        formData.set('resolution', $('#nano_banana_2_resolution').val() || '1K');
        formData.set('output_format', $('#nano_banana_2_output_format').val() || 'png');
        formData.set('google_search', $('#nano_banana_2_google_search').val() ?? '0');

        function sendMainRequest() {
            const description = $('#description_nano_banana_2').val();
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
                        document.getElementById("nano_banana_2_generator_button").disabled = false;
                        document.getElementById("nano_banana_2_generator_button").innerHTML = "Regenerate";

                        toastr.error(res.message);
                        hideLoadingIndicators();
                        return;
                    }

                    if (res.image_credits !== undefined) {
                        window.dispatchEvent(new CustomEvent('image-credits-updated', { detail: { image_credits: res.image_credits } }));
                    }

                    @if ($openai->type == 'image')
                    toastr.success(`Image Generated Successfully in ${res.image_storage}`);
                    @elseif ($openai->type == 'video')
                        resultVideoId = res.id;
                    @else
                    toastr.success("{{ __('Generated Successfully!') }}");
                    @endif

                    document.getElementById("nano_banana_2_generator_button").disabled = false;
                    document.getElementById("nano_banana_2_generator_button").innerHTML = "Regenerate";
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

                            const downloadBtn = imageResultTemplate.querySelector('.lqd-image-result-download');
                            if (downloadBtn) {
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
                        });
                        @endif
                        hideLoadingIndicators();
                    }, 1500);
                },
                error: function(error) {
                    console.error(error);
                    @if ($openai->type == 'image')
                    toastr.error("{{ __('Failed to generate image, please try again') }}");
                    @else
                    toastr.error("{{ __('Failed to generate, please try again') }}");
                    @endif
                    document.getElementById("nano_banana_2_generator_button").disabled = false;
                    document.getElementById("nano_banana_2_generator_button").innerHTML = "{{ __('Generate') }}";
                    Alpine.store('appLoadingIndicator').hide();
                    hideLoadingIndicators();
                }
            });
        }

        // Append files then send main request
        sendMainRequest();

        return false;
    }
</script>

