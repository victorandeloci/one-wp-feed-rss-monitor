/**
 * Configurações e execução manual do Feed RSS Monitor.
 */
(function () {
	'use strict';

	var config = window.oneRssMonitor || {};
	var i18n = config.i18n || {};

	function showNotice(message, type) {
		var notice = document.getElementById('one_wp_feed_rss_monitor_notice');
		if (!notice) {
			return;
		}

		notice.className = 'notice notice-' + (type === 'success' ? 'success' : 'error');
		notice.textContent = message;
		notice.style.display = 'block';
	}

	function parseResponse(response) {
		return response.json().catch(function () {
			return { success: false, data: { message: i18n.genericError || 'Resposta inválida.' } };
		});
	}

	var idsToTerms = {};
	var idsToTermsInput = document.getElementById('one_wp_feed_rss_monitor_ids_to_terms');

	if (idsToTermsInput && idsToTermsInput.value) {
		try {
			idsToTerms = JSON.parse(idsToTermsInput.value) || {};
		} catch (error) {
			idsToTerms = {};
		}
	}

	document.querySelectorAll('#one_wp_feed_rss_monitor_form .term').forEach(function (termInput) {
		var id = termInput.getAttribute('data-id');

		if (termInput.value) {
			idsToTerms[id] = termInput.value;
		}

		termInput.addEventListener('keyup', function () {
			if (this.value) {
				idsToTerms[this.getAttribute('data-id')] = this.value;
			} else {
				delete idsToTerms[this.getAttribute('data-id')];
			}
		});
	});

	var form = document.getElementById('one_wp_feed_rss_monitor_form');
	if (form) {
		form.addEventListener('submit', function (event) {
			event.preventDefault();

			var defaultCategory = document.querySelector('select[name="one_wp_feed_rss_monitor_default_cat"]');
			if (!defaultCategory || !defaultCategory.value) {
				showNotice('Selecione uma categoria padrão.', 'error');
				return;
			}

			var feedUrls = [];
			document.getElementsByName('one_wp_feed_rss_monitor_feed_url').forEach(function (input) {
				if (input.value.trim()) {
					feedUrls.push(input.value.trim());
				}
			});

			var alertEmailInput = document.getElementById('one_wp_feed_rss_monitor_alert_email');

			var formData = new FormData();
			formData.append('action', 'one_wp_feed_rss_monitor_save');
			formData.append('feed_url_list', JSON.stringify(feedUrls));
			formData.append('default_category_id', defaultCategory.value);
			formData.append('alert_email', alertEmailInput ? alertEmailInput.value.trim() : '');
			formData.append('ids_to_terms', JSON.stringify(idsToTerms));
			formData.append('nonce', config.nonce || '');

			showNotice(i18n.saving || 'Salvando...', 'success');

			fetch(config.ajaxUrl, {
				method: 'POST',
				body: formData
			})
				.then(parseResponse)
				.then(function (json) {
					var message = json && json.data && json.data.message ? json.data.message : i18n.genericError;
					showNotice(message, json && json.success ? 'success' : 'error');
				})
				.catch(function () {
					showNotice(i18n.genericError || 'Erro inesperado.', 'error');
				});
		});
	}

	var jobBtn = document.getElementById('one_wp_feed_rss_monitor_job_btn');
	if (jobBtn) {
		jobBtn.addEventListener('click', function () {
			var responseElement = document.getElementById('one_wp_feed_rss_monitor_job_response');

			jobBtn.disabled = true;
			document.body.style.cursor = 'wait';
			if (responseElement) {
				responseElement.textContent = i18n.running || 'Buscando episódios...';
			}
			showNotice(i18n.running || 'Buscando episódios...', 'success');

			var formData = new FormData();
			formData.append('action', 'one_wp_feed_rss_monitor_update_posts_episodes');
			formData.append('nonce', config.nonce || '');

			fetch(config.ajaxUrl, {
				method: 'POST',
				body: formData
			})
				.then(parseResponse)
				.then(function (json) {
					var message = json && json.data && json.data.message ? json.data.message : i18n.genericError;
					var details = json && json.data && Array.isArray(json.data.details) ? json.data.details : [];

					if (responseElement) {
						responseElement.textContent = details.join('\n');
						responseElement.style.whiteSpace = 'pre-line';
					}

					showNotice(message, json && json.success ? 'success' : 'error');
				})
				.catch(function () {
					showNotice(i18n.genericError || 'Erro inesperado.', 'error');
				})
				.finally(function () {
					jobBtn.disabled = false;
					document.body.style.cursor = 'default';
				});
		});
	}

	document.querySelectorAll('.one_wp_feed_rss_monitor_archive_btn').forEach(function (btn) {
		btn.addEventListener('click', function () {
			var postId = btn.getAttribute('data-post-id');
			if (!postId) {
				return;
			}

			btn.disabled = true;
			document.body.style.cursor = 'wait';
			showNotice(i18n.archiving || 'Baixando e hospedando o episódio localmente...', 'success');

			var formData = new FormData();
			formData.append('action', 'one_wp_feed_rss_monitor_archive_episode');
			formData.append('post_id', postId);
			formData.append('nonce', config.nonce || '');

			fetch(config.ajaxUrl, {
				method: 'POST',
				body: formData
			})
				.then(parseResponse)
				.then(function (json) {
					var message = json && json.data && json.data.message ? json.data.message : i18n.genericError;
					showNotice(message, json && json.success ? 'success' : 'error');
					if (json && json.success) {
						window.setTimeout(function () { window.location.reload(); }, 800);
					}
				})
				.catch(function () {
					showNotice(i18n.genericError || 'Erro inesperado.', 'error');
				})
				.finally(function () {
					btn.disabled = false;
					document.body.style.cursor = 'default';
				});
		});
	});

	var addFeedBtn = document.getElementById('one_wp_feed_rss_monitor_add_btn');
	if (addFeedBtn) {
		addFeedBtn.addEventListener('click', function (event) {
			event.preventDefault();

			var input = document.createElement('input');
			input.setAttribute('type', 'text');
			input.setAttribute('name', 'one_wp_feed_rss_monitor_feed_url');
			input.classList.add('regular-text');
			input.style.marginTop = '.5rem';

			var container = document.getElementById('one_wp_feed_rss_monitor_feeds_container');
			if (container) {
				container.appendChild(input);
			}
		});
	}
})();
