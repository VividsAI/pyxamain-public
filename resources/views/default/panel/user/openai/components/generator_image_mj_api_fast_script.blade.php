<script>
    function sendMjApiFastGeneratorForm(ev) {
        const e = ev || window.event;
        if (e) {
            e.preventDefault();
            e.stopPropagation();
        }

        const submitBtn = document.getElementById("mj_api_fast_generator_button");
        if (!submitBtn) {
            return false;
        }

        submitBtn.disabled = true;
        submitBtn.innerHTML = magicai_localize.please_wait;

        Alpine.store('appLoadingIndicator').show();
        submitBtn.classList.add('lqd-form-submitting');

        var formData = new FormData();
        formData.append('post_type', '{{ $openai->slug }}');
        formData.append('openai_id', {{ $openai->id }});
        formData.append('custom_template', {{ $openai->custom_template }});

        const prompt = $("#mj_api_fast_prompt").val() || $("#description_midjourney").val() || $("#description").val();
        formData.append('description', prompt);
        formData.append('description_midjourney', prompt);

        formData.append('model', '{{ \App\Domains\Entity\Enums\EntityEnum::MJ_API_FAST->value }}');
        formData.append('image_number_of_images', 1);
        formData.append('image_generator', '{{ \App\Domains\Entity\Enums\EntityEnum::MJ_API_FAST->value }}');

        // Map UI fields to params
        formData.append('aspect_ratio', $('#mj_api_fast_aspect_ratio').val() || 'auto');
        formData.append('version', $('#mj_api_fast_version').val() || '7');
        formData.append('stylization', $('#mj_api_fast_stylization').val() || '100');
        formData.append('weirdness', $('#mj_api_fast_weirdness').val() || '0');
        formData.append('variety', $('#mj_api_fast_variety').val() || '0');
        formData.append('watermark', $('#mj_api_fast_watermark').val() || '');
        formData.append('enable_translation', $('#mj_api_fast_enable_translation').val() || '0');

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
                    submitBtn.disabled = false;
                    submitBtn.innerHTML = "Regenerate";
                    toastr.error(res.message);
                    Alpine.store('appLoadingIndicator').hide();
                    hideLoadingIndicators();
                    return;
                }

                if (res.image_credits !== undefined) {
                    window.dispatchEvent(new CustomEvent('image-credits-updated', { detail: { image_credits: res.image_credits } }));
                }

                @if ($openai->type == 'image')
                    toastr.success(`{{ __('Image Generated Successfully in') }} ${res.image_storage || ''}`);
                @else
                    toastr.success("{{ __('Generated Successfully!') }}");
                @endif

                submitBtn.disabled = false;
                submitBtn.innerHTML = "Regenerate";
                Alpine.store('appLoadingIndicator').hide();

                @if ($openai->type == 'image')
                setTimeout(function () {
                    const images = res.images;
                    if (!images || !images.length) return;

                    const origin = window.location.origin || (window.location.protocol + '//' + window.location.host);
                    const imageContainer = document.querySelector('.image-results');
                    if (!imageContainer) return;

                    const tpl = document.querySelector('#image_result');
                    if (!tpl || !tpl.content) return;

                    images.forEach(function (image) {
                        const imageResultTemplate = tpl.content.cloneNode(true);
                        const deleteUrl = origin + '/dashboard/user/openai/documents/delete/image/' + image.slug;

                        const card = imageResultTemplate.querySelector('.image-result');
                        card.setAttribute('data-id', image.id);
                        if (image.request_id) {
                            card.setAttribute('data-request-id', image.request_id);
                        }
                        if (image.status !== 'IN_QUEUE') {
                            card.classList.remove('lqd-is-loading');
                        }
                        card.setAttribute('data-generator', 'mjapi');

                        const imgEl = imageResultTemplate.querySelector('.lqd-image-result-img');
                        imgEl.setAttribute('src', image.output);
                        imgEl.setAttribute('id', image.img_id);

                        imageResultTemplate.querySelector('.lqd-image-result-type').innerHTML = 'KIE';

                        const viewBtn = imageResultTemplate.querySelector('.lqd-image-result-view');
                        viewBtn.setAttribute('data-payload', JSON.stringify(image));
                        viewBtn.setAttribute('id', image.img_id + '-payload');

                        imageResultTemplate.querySelector('.lqd-image-result-delete').setAttribute('href', deleteUrl);

                        const downloadBtn = imageResultTemplate.querySelector('.lqd-image-result-download');
                        if (downloadBtn) {
                            const imageUrl = image.output_url || image.output || '';
                            const imageSlug = image.slug || 'image';
                            downloadBtn.setAttribute('href', '#');
                            downloadBtn.setAttribute('id', image.img_id + '-download');
                            downloadBtn.onclick = function (e) {
                                e.preventDefault();
                                if (imageUrl && typeof downloadImage === 'function') {
                                    downloadImage(imageUrl, imageSlug);
                                }
                            };
                        }

                        const editButton = imageResultTemplate.querySelector('.lqd-image-result-edit');
                        if (editButton) {
                            editButton.setAttribute('href', origin + '/dashboard/user/advanced-image?image_id=' + image.id);
                        }

                        const titleEl = imageResultTemplate.querySelector('.lqd-image-result-title');
                        const input = image.input || '';
                        titleEl.setAttribute('title', input);
                        titleEl.innerText = input.length > 30 ? input.substring(0, 30) + '...' : input;

                        imageContainer.insertBefore(imageResultTemplate, imageContainer.firstChild);
                    });

                    if (typeof refreshFsLightbox === 'function') {
                        refreshFsLightbox();
                    }
                }, 0);
                @endif
            },
            error: function(xhr) {
                submitBtn.disabled = false;
                submitBtn.innerHTML = "{{ __('Generate') }}";
                Alpine.store('appLoadingIndicator').hide();
                hideLoadingIndicators();

                if (xhr.responseJSON && xhr.responseJSON.message) {
                    toastr.error(xhr.responseJSON.message);
                } else {
                    toastr.error("{{ __('Something went wrong') }}");
                }
                return false;
            }
        });
        return false;
    }
</script>

