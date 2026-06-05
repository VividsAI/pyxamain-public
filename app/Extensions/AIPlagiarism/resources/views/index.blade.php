@extends('panel.layout.app', ['disable_tblr' => true])
@section('title', __('AI Plagiarism'))
@section('titlebar_subtitle', __('Analyze text, comparing it against a vast database online content to identify potential plagiarism'))

@section('content')
    <div class="py-10">
        <div class="lqd-plagiarism-wrap flex flex-wrap justify-between gap-y-5">
            <div class="w-full lg:w-[48%]">
                <form
                    class="flex flex-col gap-5"
                    id="scan_content_form"
                    onsubmit="return sendScanRequest();"
                    enctype="multipart/form-data"
                >
                    <x-card size="xs">
                        <h4 class="my-0">
                            {{ __('Add Content') }}

                            <small
                                class="ms-3 font-normal"
                                id="content_length"
                            >
								{{ $app_is_demo ? 2108 : 0 }}/5000
							</small>
                        </h4>
                    </x-card>

					@if($app_is_demo)
					<div class="contenteditable-container mt-2">
						<div
							class="contenteditable-placeholder h-[600px] rounded-lg border p-4"
							style="height: 700px !important"
							id="content_scan"
							data-placeholder="{{ __('Content Here...') }}"
							contenteditable="true"
						>
								Food culture is a rich tapestry that embodies history, tradition, identity, and community. It is more than just sustenance; food culture is a profound expression of humanity itself. Every cuisine has its unique stories and practices, offering insights into the lives and values of the people who create and consume it.<br><br>
								At its core, food culture reflects geography and history. For example, Japanese cuisine, renowned for its simplicity and aesthetic presentation, mirrors Japan's island geography, abundant seafood resources, and Buddhist influences promoting minimalism. Similarly, the spice-rich, flavorful dishes of Indian cuisine tell tales of ancient trade routes, diverse regional climates, and vibrant cultural interactions.<br><br>
								Food rituals and etiquette also form crucial components of food culture. French gastronomy emphasizes meticulous meal courses, precise etiquette, and the social aspect of dining, while Ethiopian dining culture involves communal eating, where dishes are shared from a single plate, symbolizing unity and togetherness.<br><br>
								Food culture is not static; it continuously evolves, influenced by globalization, migration, and innovation. The global popularity of dishes like sushi, tacos, or pasta demonstrates how culinary practices transcend their geographic boundaries, becoming beloved staples worldwide. This cultural exchange enriches culinary diversity, promoting appreciation and understanding among different societies.<br><br>
								Moreover, food culture significantly impacts sustainability. Traditional culinary practices often embody sustainable principles—using local, seasonal ingredients and minimizing waste. Reviving and preserving these practices can play a vital role in global sustainability efforts.<br><br>
								Ultimately, understanding food culture allows us to connect more deeply with one another. It fosters empathy, preserves heritage, and encourages respect for diversity. Whether it's through sharing meals, exploring new cuisines, or reviving traditional recipes, engaging with food culture enriches our lives and strengthens our connections to our past, our environment, and each other.<br><br>
							</div>
					</div>
					@else

						<x-forms.input
							class="tinymce h-[600px] border-border"
							id="content_scan"
							name="content_scan"
							rows="20"
							required
							type="textarea"
						/>
					@endif

                    <div
                        class="tinymce hidden h-[600px] overflow-y-scroll rounded-xl border"
                        id="content_result"
                        name="content_result"
                    ></div>

					@if($app_is_demo)
						<x-button
							id="scan_btn"
							size="lg"
							form="scan_content_form"
							type="submit"
							onclick="return toastr.error('This feature is disabled in Demo version.')"
						>
							{{ __('Scan for Plagiarism') }}
						</x-button>
					@else
						<div class="flex flex-wrap gap-3">
							<x-button
								id="scan_btn"
								size="lg"
								class="flex-1"
								form="scan_content_form"
								type="submit"
								onclick="return sendScanRequest()"
							>
								{{ __('Scan for Plagiarism') }}
							</x-button>
							<x-button
								id="scan_again_btn"
								class="hidden flex-1"
								size="lg"
								type="button"
								variant="outline"
								onclick="return resetPlagiarismScan()"
							>
								{{ __('Scan Again') }}
							</x-button>
						</div>
					@endif


                </form>
            </div>

            <div class="w-full lg:w-[48%] lg:border-s lg:ps-10">
                <h3 class="mb-7 text-center">
                    {{ __('Plagiarism Report') }}
                </h3>

                <div class="relative mb-11">
                    <p class="total_percent absolute left-1/2 top-[calc(50%-5px)] m-0 -translate-x-1/2 text-center text-heading-foreground">
                        <span class="text-[23px] font-bold">{{ $app_is_demo ? 4.56 : 0 }}</span>%
                        <br>
                        {{ __('Match') }}
                    </p>
                    <div
                        class="relative [&_.apexcharts-legend-text]:!m-0 [&_.apexcharts-legend-text]:!pe-2 [&_.apexcharts-legend-text]:ps-2 [&_.apexcharts-legend-text]:!text-heading-foreground"
                        id="chart-credit"
                    ></div>
                </div>

				@if($app_is_not_demo)
					<x-card
						class="mb-5"
						size="xs"
					>
						<h4
							class="my-0"
							id="result_text"
						>
							{{ __('Result Found') }}
						</h4>
					</x-card>

					<p
						class="mb-4 hidden text-center text-2xs text-muted"
						id="plagiarism_scan_summary"
					></p>

					<div class="lqd-plagiarism-results scan_results mb-4 flex w-full flex-col gap-3"></div>

					<p
						class="scan_results_empty m-0 hidden rounded-xl border border-dashed px-4 py-5 text-center text-sm text-muted"
						id="scan_results_empty"
					>
						{{ __('No matching sources found. Your content appears unique.') }}
					</p>
				@else
					<div class="lqd-plagiarism-results scan_results flex w-full flex-col gap-5">
						<div class="lqd-plagiarism-result-item flex rounded-2xl px-4 shadow-lg shadow-black/5 dark:shadow-white/[2%]">
							<div class="flex w-4/5 items-center justify-start gap-2 py-4">
								<p class="result_index size-6 m-0 inline-flex shrink-0 items-center justify-center rounded-full bg-heading-foreground/10 text-xs font-medium text-heading-foreground">
									1
								</p>
								<a
									class="result_url flex w-full items-center gap-2 truncate text-xs"
									href="https://unplazagrill.com/2024/10/08/unveiling-the-rich-tapestry-of-kosher-food-history/"
									target="_blank"
								>
									<x-tabler-link class="size-4" />
									<span class="result_url_p">
                       	 https://unplazagrill.com/2024/10/08/unveiling-the-rich-tapestry-of-kosher-food-history/
                    			</span>
								</a>
							</div>
							<div class="w-1/5 border-s py-4 text-center">
								<p class="m-0 text-2xs font-medium">{{ __('Match') }}</p>
								<p class="result_percent m-0 text-xs font-bold text-red-500">4.56%</p>
							</div>
						</div>
					</div>
				@endif



            </div>
        </div>
    </div>

    <template id="result_template">
        <div class="lqd-plagiarism-result-item flex rounded-2xl px-4 shadow-lg shadow-black/5 dark:shadow-white/[2%]">
            <div class="flex w-4/5 items-center justify-start gap-2 py-4">
                <p class="result_index size-6 m-0 inline-flex shrink-0 items-center justify-center rounded-full bg-heading-foreground/10 text-xs font-medium text-heading-foreground">
                    1
                </p>
                <a
                    class="result_url flex w-full items-center gap-2 truncate text-xs"
                    href="#"
                    target="_blank"
                >
                    <x-tabler-link class="size-4" />
                    <span class="result_url_p">
                        https://themeforest.net/item/...
                    </span>
                </a>
            </div>
            <div class="w-1/5 border-s py-4 text-center">
                <p class="m-0 text-2xs font-medium">{{ __('Match') }}</p>
                <p class="result_percent m-0 text-xs font-bold text-red-500">52%</p>
            </div>
        </div>
    </template>

    <template>
        <span class="hover:bg-red-50">Hello</span>
    </template>

    <div
        class="absolute"
        id="contextMenu"
    >
        <ul class="dropdown-menu block w-[250px] rounded-md border-none p-2 shadow-md">
            <li
                class="flex items-center justify-start p-2 hover:opacity-80"
                id="updateWriting"
            >
                <x-tabler-checks class="size-4" />
                <p class="mx-2 my-0">
                    {{ __('Update Content') }}
                </p>
            </li>
        </ul>
    </div>
@endsection

@push('script')
    <script>
        var total_percent =  {{ $app_is_demo ? 4.56 : 0 }};
        var chart = undefined;

        function renderChart(percent) {
            const options = {
                series: [percent, 100 - percent],
                labels: [('Plagiarized'), ('Unique')],
                colors: ['#D4534A', '#1CA685'],
                chart: {
                    type: 'donut',
                    height: 205,
                },
                legend: {
                    position: 'bottom',
                    fontFamily: 'inherit',
                },
                plotOptions: {
                    pie: {
                        startAngle: -90,
                        endAngle: 90,
                        offsetY: 0,
                        donut: {
                            size: '75%',
                        }
                    },
                },
                grid: {
                    padding: {
                        bottom: -130
                    }
                },
                stroke: {
                    width: 5,
                    colors: 'var(--tblr-body-bg)'
                },
                responsive: [{
                    // breakpoint: 480,
                    options: {
                        chart: {
                            width: 280,
                            height: 250
                        },
                    }
                }],
                dataLabels: {
                    enabled: false,
                }
            };
            if (chart) {
                chart.updateSeries([percent, 100 - percent]);
            } else {
                chart = (new ApexCharts(document.getElementById('chart-credit'), options));
                chart.render();
            }
        }

        document.addEventListener("DOMContentLoaded", function() {
            "use strict";
            renderChart(total_percent);

        });
    </script>

    <script src="/themes/default/assets/libs/apexcharts/dist/apexcharts.min.js"></script>
    <script>
        var $contextMenu = $("#contextMenu");
        var selectedSentence = undefined;
        $contextMenu.hide();
        function getScanText() {
            const $el = $("#content_scan");
            return ($el.val() || $el.text() || '').trim();
        }

        function updateContentLength() {
            $("#content_length").text(getScanText().length + "/5000");
        }

        $("#content_scan").on('input', updateContentLength);
        updateContentLength();
        $("body").on("contextmenu", ".sentence", function(e) {
            selectedSentence = $(this);
            $contextMenu.css({
                display: "block"
            });
            $contextMenu.css({
                display: "fixed",
                left: e.pageX,
                top: e.pageY
            });
            return false;
        });

        $('html').click(function() {
            $contextMenu.hide();
        });

        $("#updateWriting").click(function(e) {
            let formData = new FormData();
            formData.append('prompt',
                'Rewrite below content unique.');
            formData.append('content', selectedSentence.html());
            Alpine.store('appLoadingIndicator').show();
            $.ajax({
                type: "post",
                url: "/dashboard/user/openai/update-writing",
                data: formData,
                contentType: false,
                processData: false,
                success: function(data) {
                    selectedSentence.html(data.result);
                    selectedSentence.contents().unwrap();
                    Alpine.store('appLoadingIndicator').hide();
                },
                error: function(data) {
                    Alpine.store('appLoadingIndicator').hide();
                }
            });
        });
    </script>
    <script>
        function escapeHtml(text) {
            return $('<div>').text(text || '').html();
        }

        function renderPlagiarismReport(data) {
            const report = data.report_data || {};
            const sources = Array.isArray(report.sources) ? report.sources.slice() : [];
            const nodes = Array.isArray(report.nodes) ? report.nodes : [];
            const stats = report.scan_stats || {};
            const scanText = getScanText();

            sources.sort((a, b) => (b.plagiarism_percent || 0) - (a.plagiarism_percent || 0));
            sources.forEach((source, i) => { source.index = i; });

            total_percent = sources.length > 0
                ? parseFloat(sources[0].plagiarism_percent) || 0
                : parseFloat(report.overall_score ?? data.result?.score ?? 0) || 0;

            renderChart(total_percent);
            $(".total_percent span").text(Number(total_percent).toFixed(2));

            const flagged = stats.total_plagiarism_words ?? 0;
            $("#plagiarism_scan_summary")
                .text(flagged + " {{ __('flagged') }} · " + sources.length + " {{ __('sources') }}")
                .removeClass('hidden');

            $("#result_text").text("{{ __('Result Found') }} (" + sources.length + ")");
            $(".scan_results").empty();

            if (sources.length === 0) {
                $("#scan_results_empty").removeClass('hidden');
            } else {
                $("#scan_results_empty").addClass('hidden');
                sources.slice(0, 5).forEach((source, i) => {
                    const resultTemplate = document.querySelector("#result_template").content.cloneNode(true);
                    $(resultTemplate.querySelector('.result_index')).text(i + 1);
                    $(resultTemplate.querySelector('.result_url_p')).text(source.link?.name || '');
                    $(resultTemplate.querySelector('.result_url')).attr('href', source.link?.urls?.[0] || '#');
                    $(resultTemplate.querySelector('.result_percent')).text((source.plagiarism_percent || 0) + "%");
                    $(".scan_results").append(resultTemplate);
                });
            }

            let reContent = "";
            nodes.forEach((node) => {
                const plagiarized = node.plagiarized === true || (Array.isArray(node.sources) && node.sources.length > 0);
                const tColor = plagiarized ? "#FF01011A" : "#1CA6851A";
                reContent += "<span class='sentence hover:opacity-80 cursor-pointer' style='background-color:" + tColor + "'>" +
                    escapeHtml(node.text || '').replace(/\n/g, '<br>') +
                    "</span>";
            });

            if (!reContent && scanText) {
                reContent = escapeHtml(scanText).replace(/\n/g, '<br>');
            }

            $("#content_result").removeClass('hidden').html(reContent);
            $("#content_scan").addClass('hidden');
            $("#scan_btn").addClass('hidden');
            $("#scan_again_btn").removeClass('hidden');

            const formData_ = new FormData();
            formData_.append('input', scanText);
            formData_.append('percent', total_percent);
            formData_.append('text', reContent);

            $.ajax({
                type: "post",
                headers: { 'X-CSRF-TOKEN': "{{ csrf_token() }}" },
                url: "/dashboard/user/openai/plagiarismsave",
                data: formData_,
                contentType: false,
                processData: false,
            });
        }

        function resetPlagiarismScan() {
            $("#content_result").addClass('hidden').empty();
            $("#content_scan").removeClass('hidden').show();
            $("#scan_btn").removeClass('hidden');
            $("#scan_again_btn").addClass('hidden');
            $(".scan_results").empty();
            $("#scan_results_empty").addClass('hidden');
            $("#plagiarism_scan_summary").addClass('hidden');
            $("#result_text").text("{{ __('Result Found') }}");
            return false;
        }

        function sendScanRequest(ev) {
            "use strict";
            ev?.preventDefault();

            const scanText = getScanText();

            if (scanText.length < 100) {
                toastr.warning('{{ __('The length of content should be bigger than 100 characters.') }}');
                return false;
            }

            const formData = new FormData();
            formData.append('text', scanText);

            Alpine.store('appLoadingIndicator').show();
            $('#scan_btn').prop('disabled', true);

            $.ajax({
                type: "post",
                headers: { 'X-CSRF-TOKEN': "{{ csrf_token() }}" },
                url: "/dashboard/user/openai/plagiarismcheck",
                data: formData,
                contentType: false,
                processData: false,
                success: function(data) {
                    $('#scan_btn').prop('disabled', false);
                    Alpine.store('appLoadingIndicator').hide();

                    if (!data || !data.report_data) {
                        toastr.warning('{{ __('Unexpected response from plagiarism service.') }}');
                        return;
                    }

                    try {
                        renderPlagiarismReport(data);
                    } catch (e) {
                        console.error(e);
                        toastr.warning('{{ __('Could not display plagiarism results.') }}');
                    }
                },
                error: function(xhr) {
                    const message = xhr.responseJSON?.message || '{{ __('Something went wrong. Please try again.') }}';
                    toastr.warning(message);
                    Alpine.store('appLoadingIndicator').hide();
                    $('#scan_btn').prop('disabled', false);
                }
            });

            return false;
        }
    </script>
@endpush
