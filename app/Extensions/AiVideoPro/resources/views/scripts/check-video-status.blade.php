<script>
	function checkVideoStatus() {
		const terminalStatuses = ['complete', 'completed', 'failed', 'error', 'cancelled', 'canceled'];

		const cards = Array.from(
			document.querySelectorAll('#videos-container .image-result')
		);

		const inProgressCards = cards.filter((card) => {
			const status = (card.dataset.status || '').toLowerCase();
			return status && !terminalStatuses.includes(status);
		});

		if (!inProgressCards.length) {
			return;
		}

		const ids = inProgressCards
			.map((card) => card.id.replace('video-', ''))
			.filter((id) => id);

		if (!ids.length) {
			return;
		}

		const params = new URLSearchParams();
		ids.forEach((id) => params.append('ids[]', id));

		const url = '{!! route('dashboard.user.ai-video-pro.check') !!}' + '?' + params.toString();

		fetch(url)
			.then(response => response.json())
			.then(data => {
				for (const [id, item] of Object.entries(data.data || {})) {
					const videoElement = document.getElementById(item.divId);
					if (videoElement) {
						videoElement.innerHTML = item.html;
						if (item.status) {
							videoElement.dataset.status = String(item.status).toLowerCase();
						}
					}
				}
			})
			.catch(error => console.error('AI Video Pro status error:', error));
	}

	function initAiVideoProStatusPolling() {
		if (window.__aiVideoProStatusPollingInitialized) {
			return;
		}
		window.__aiVideoProStatusPollingInitialized = true;

		setInterval(checkVideoStatus, 30000);
	}

	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', initAiVideoProStatusPolling);
	} else {
		initAiVideoProStatusPolling();
	}
</script>
