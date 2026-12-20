(function () {
	'use strict';

	var config = window.YBPCXF_PUBLIC || {};
	var instances = {};

	function getInstanceId(instance) {
		return instance ? (instance.getAttribute('data-instance-id') || '') : '';
	}


	var observedForms = new WeakMap();
	var verifying = new WeakSet();
	var verified = new WeakSet();
	var nativeSubmitting = new WeakSet();
	var providerScripts = new Map();

	function prepareSignal(form) {
		if (!form || observedForms.has(form) || !form.elements.ybpcxf_elapsed_ms) {
			return;
		}
		observedForms.set(form, window.performance && typeof window.performance.now === 'function' ? window.performance.now() : null);
		if (!window.crypto || !window.crypto.getRandomValues) {
			return;
		}
		var alphabet = 'abcdefghijklmnopqrstuvwxyz0123456789';
		var bytes = new Uint8Array(16);
		for (var attempt = 0; attempt < 8; attempt++) {
			window.crypto.getRandomValues(bytes);
			var key = alphabet[bytes[0] % 26];
			for (var i = 1; i < bytes.length; i++) {
				key += alphabet[bytes[i] % 36];
			}
			var name = 'ybpcxf_field[' + key + ']';
			if (form.elements.namedItem(name) || form.elements.namedItem(name + '[]')) {
				continue;
			}
			var field = document.createElement('input');
			field.name = name;
			field.type = 'text';
			field.hidden = true;
			field.tabIndex = -1;
			field.autocomplete = 'off';
			field.setAttribute('aria-hidden', 'true');
			field.setAttribute('data-ybpcxf-decoy', '');
			form.appendChild(field);
			return;
		}
	}

	function historyHtml(node) {
		var copy = node.cloneNode(true);
		copy.querySelectorAll('[data-ybpcxf-decoy]').forEach(function (field) { field.remove(); });
		return copy.innerHTML;
	}

	function loadProvider(provider, key) {
		var url = provider === 'turnstile'
			? 'https://challenges.cloudflare.com/turnstile/v0/api.js?render=explicit'
			: 'https://www.google.com/recaptcha/api.js?render=' + encodeURIComponent(key);
		if (!providerScripts.has(url)) {
			providerScripts.set(url, new Promise(function (resolve, reject) {
				var script = document.createElement('script');
				script.src = url;
				script.async = true;
				var timer = window.setTimeout(fail, 12000);
				function fail() {
					window.clearTimeout(timer);
					providerScripts.delete(url);
					script.remove();
					reject(new Error('Verification could not load'));
				}
				script.onerror = fail;
				script.onload = function () {
					window.clearTimeout(timer);
					resolve();
				};
				document.head.appendChild(script);
			}));
		}
		return providerScripts.get(url);
	}

	function providerToken(container) {
		var provider = container.dataset.ybpcxfCaptcha;
		var key = container.dataset.sitekey;
		if (!key) {
			return Promise.reject(new Error('Verification is not configured'));
		}
		return loadProvider(provider, key).then(function () {
			return new Promise(function (resolve, reject) {
				var widget;
				var timeout = window.setTimeout(failed, provider === 'recaptcha' ? 12000 : 120000);
				function finish(callback, value) {
					window.clearTimeout(timeout);
					if (widget !== undefined) {
						window.turnstile.remove(widget);
						widget = undefined;
					}
					callback(value);
				}
				function failed() {
					finish(reject, new Error('Verification failed'));
				}
				try {
					if (provider === 'recaptcha') {
						window.grecaptcha.ready(function () {
							Promise.resolve().then(function () {
								return window.grecaptcha.execute(key, { action: 'ybpcxf_send' });
							}).then(function (token) {
								if (typeof token !== 'string' || !token) {
									failed();
									return;
								}
								finish(resolve, token);
							}, failed);
						});
						return;
					}
					widget = window.turnstile.render(container, {
						sitekey: key,
						action: 'ybpcxf_send',
						execution: 'execute',
						appearance: 'interaction-only',
						'response-field': false,
						callback: function (token) { finish(resolve, token); },
						'error-callback': failed,
						'expired-callback': failed
					});
					window.turnstile.execute(widget);
				} catch (error) {
					failed();
				}
			});
		});
	}

	function hideVerificationNotice(container) {
		container.querySelectorAll('[data-ybpcxf-verification-message]').forEach(function (item) { item.hidden = true; });
	}

	function verifyBeforeSubmit(event, form) {
		var container = form.querySelector('[data-ybpcxf-captcha]');
		var button = event.submitter || null;
		if (!container || (button && button.value === 'edit')) {
			return false;
		}
		if (verified.has(form)) {
			verified.delete(form);
			return false;
		}
		event.preventDefault();
		if (verifying.has(form)) {
			return true;
		}
		verifying.add(form);
		var message = form.querySelector('[data-ybpcxf-verification-message]');
		if (message) {
			message.textContent = config.captchaChecking || 'Verifying your submission…';
			message.hidden = false;
		}
		if (button) {
			button.disabled = true;
		}
		function continueSubmission(token) {
			if (!document.contains(form)) {
				return;
			}
			form.elements.ybpcxf_captcha_token.value = token;
			if (button) {
				button.disabled = false;
			}
			verified.add(form);
			if (typeof form.requestSubmit === 'function') {
				button ? form.requestSubmit(button) : form.requestSubmit();
			} else {
				if (button && button.name) {
					var action = document.createElement('input');
					action.type = 'hidden';
					action.name = button.name;
					action.value = button.value;
					form.appendChild(action);
				}
				window.HTMLFormElement.prototype.submit.call(form);
			}
		}
		function showVerificationError() {
			if (message) {
				message.textContent = config.captchaFailed || 'Verification did not complete. Please reload the page and try again.';
				message.hidden = false;
			}
		}
		providerToken(container).then(continueSubmission, function () {
			if (container.dataset.ybpcxfCaptcha === 'recaptcha') {
				// Let the server record the request as held when Google verification is unavailable.
				continueSubmission('');
			} else {
				showVerificationError();
			}
		}).catch(showVerificationError).finally(function () {
			verified.delete(form);
			verifying.delete(form);
			if (button && document.contains(form) && !form.closest('.ybpcxf-is-processing')) {
				button.disabled = false;
			}
		});
		return true;
	}
	function getStageNode(instance) {
		return instance ? instance.querySelector('.ybpcxf-stage') : null;
	}

	function getStage(instance) {
		return instance ? (instance.getAttribute('data-stage') || 'input') : 'input';
	}

	function mergeHistoryState(ybpcxfState) {
		var state = {};
		if (window.history.state && typeof window.history.state === 'object') {
			Object.keys(window.history.state).forEach(function (key) {
				state[key] = window.history.state[key];
			});
		}
		state.ybpcxf = ybpcxfState;
		return state;
	}

	function collectFieldValues(instance) {
		var values = [];
		if (!instance) {
			return values;
		}
		instance.querySelectorAll('input, textarea, select').forEach(function (control) {
			if (control.hasAttribute('data-ybpcxf-decoy') || !control.name || control.name.indexOf('ybpcxf_field[') !== 0) {
				return;
			}
			if ((control.type === 'checkbox' || control.type === 'radio') && !control.checked) {
				return;
			}
			if (control.tagName === 'SELECT' && control.multiple) {
				Array.prototype.forEach.call(control.options, function (option) {
					if (option.selected) {
						values.push([control.name, option.value]);
					}
				});
				return;
			}
			values.push([control.name, control.value]);
		});
		return values;
	}

	function restoreFieldValues(instance, values) {
		if (!instance || !Array.isArray(values)) {
			return;
		}
		var grouped = {};
		values.forEach(function (pair) {
			if (!Array.isArray(pair) || pair.length < 2) {
				return;
			}
			if (!grouped[pair[0]]) {
				grouped[pair[0]] = [];
			}
			grouped[pair[0]].push(String(pair[1]));
		});

		instance.querySelectorAll('input, textarea, select').forEach(function (control) {
			if (!control.name || !grouped[control.name]) {
				return;
			}
			var fieldValues = grouped[control.name];
			if (control.type === 'checkbox' || control.type === 'radio') {
				control.checked = fieldValues.indexOf(String(control.value)) !== -1;
				return;
			}
			if (control.tagName === 'SELECT' && control.multiple) {
				Array.prototype.forEach.call(control.options, function (option) {
					option.selected = fieldValues.indexOf(String(option.value)) !== -1;
				});
				return;
			}
			control.value = fieldValues[0];
		});
	}

	function renewSubmissionToken(instance) {
		if (!instance) {
			return;
		}
		var field = instance.querySelector('input[name="ybpcxf_submission_token"]');
		if (!field) {
			return;
		}
		var token = '';
		if (window.crypto && window.crypto.getRandomValues) {
			var bytes = new Uint8Array(16);
			window.crypto.getRandomValues(bytes);
			token = Array.prototype.map.call(bytes, function (value) {
				return value.toString(16).padStart(2, '0');
			}).join('');
		} else {
			token = String(Date.now()) + String(Math.random()).replace(/\D/g, '') + String(Math.random()).replace(/\D/g, '');
		}
		field.value = token.slice(0, 64);
	}

	function makeHistoryPayload(instance, stage, html, values, scrollY) {
		return {
			version: 1,
			instanceId: getInstanceId(instance),
			formId: instance ? (instance.getAttribute('data-form-id') || '') : '',
			stage: stage,
			html: html || '',
			values: Array.isArray(values) ? values : [],
			scrollY: typeof scrollY === 'number' ? scrollY : window.pageYOffset
		};
	}

	function saveInputHistory(instance) {
		var stageNode = getStageNode(instance);
		if (!stageNode) {
			return;
		}
		var payload = makeHistoryPayload(
			instance,
			'input',
			historyHtml(stageNode),
			collectFieldValues(instance),
			window.pageYOffset
		);
		window.history.replaceState(mergeHistoryState(payload), '', window.location.href);
	}

	function dedicatedContentNodes(instance) {
		var nodes = [];
		if (!instance || instance.getAttribute('data-context') !== 'dedicated' || !instance.parentNode) {
			return nodes;
		}

		var formId = instance.getAttribute('data-form-id') || '';
		var end = instance.previousElementSibling;
		while (end && (!end.classList.contains('ybpcxf-dedicated-content-end') || end.getAttribute('data-form-id') !== formId)) {
			end = end.previousElementSibling;
		}
		if (!end) {
			return nodes;
		}

		var start = end.previousElementSibling;
		while (start && (!start.classList.contains('ybpcxf-dedicated-content-start') || start.getAttribute('data-form-id') !== formId)) {
			start = start.previousElementSibling;
		}
		if (!start) {
			return nodes;
		}

		var node = start.nextSibling;
		while (node && node !== end) {
			if (node.nodeType === 1) {
				nodes.push(node);
			}
			node = node.nextSibling;
		}
		return nodes;
	}

	function toggleDedicatedIntro(instance, stage) {
		dedicatedContentNodes(instance).forEach(function (node) {
			if (stage === 'input') {
				if (node.getAttribute('data-ybpcxf-stage-hidden') === '1') {
					node.hidden = false;
					node.removeAttribute('data-ybpcxf-stage-hidden');
				}
				return;
			}

			if (!node.hidden) {
				node.hidden = true;
				node.setAttribute('data-ybpcxf-stage-hidden', '1');
			}
		});
	}

	function applyStage(instance, stage, html, values) {
		var stageNode = getStageNode(instance);
		if (!stageNode) {
			return;
		}
		stageNode.innerHTML = html || '';
		prepareSignal(stageNode.querySelector('.ybpcxf-form'));
		hideVerificationNotice(stageNode);
		instance.setAttribute('data-stage', stage);
		toggleDedicatedIntro(instance, stage);
		if (stage === 'input') {
			restoreFieldValues(instance, values || []);
		}
	}

	function scrollToStage(instance) {
		if (!instance) {
			return;
		}
		window.requestAnimationFrame(function () {
			var top = instance.getBoundingClientRect().top + window.pageYOffset - 20;
			window.scrollTo({ top: Math.max(0, top), behavior: 'auto' });
		});
	}

	function restoreInputFallback(instance) {
		var data = instances[getInstanceId(instance)];
		if (!data || !data.inputHtml) {
			return false;
		}
		applyStage(instance, 'input', data.inputHtml, data.inputValues || []);
		window.history.replaceState(
			mergeHistoryState(makeHistoryPayload(instance, 'input', data.inputHtml, data.inputValues || [], data.inputScrollY || 0)),
			'',
			window.location.href
		);
		window.requestAnimationFrame(function () {
			window.scrollTo(0, data.inputScrollY || 0);
		});
		return true;
	}

	function rememberCurrentInput(instance) {
		var stageNode = getStageNode(instance);
		if (!stageNode) {
			return;
		}
		var id = getInstanceId(instance);
		instances[id] = instances[id] || {};
		instances[id].inputHtml = historyHtml(stageNode);
		instances[id].inputValues = collectFieldValues(instance);
		instances[id].inputScrollY = window.pageYOffset;
		saveInputHistory(instance);
	}

	function requestStage(form, submitter) {
		var instance = form.closest('.ybpcxf-instance');
		if (!instance || !config.ajaxUrl || !window.fetch || !window.history || !window.history.pushState) {
			return false;
		}

		var actionValue = submitter && submitter.name === 'ybpcxf_action' ? submitter.value : '';
		if (!actionValue) {
			var actionField = form.querySelector('[name="ybpcxf_action"]');
			actionValue = actionField ? actionField.value : 'submit';
		}

		if (actionValue === 'edit') {
			var currentState = window.history.state && window.history.state.ybpcxf;
			if (currentState && currentState.instanceId === getInstanceId(instance) && currentState.stage === 'confirm') {
				window.history.back();
			} else {
				restoreInputFallback(instance);
			}
			return true;
		}

		if (getStage(instance) === 'input') {
			rememberCurrentInput(instance);
		}

		if (instance.classList.contains('ybpcxf-is-processing')) { return true; }
		var formData = new window.FormData(form);
		if (submitter && submitter.name) {
			formData.set(submitter.name, submitter.value);
		} else {
			formData.set('ybpcxf_action', actionValue || 'submit');
		}
		formData.set('action', config.ajaxAction || 'ybpcxf_process_form');

		if (submitter) {
			submitter.disabled = true;
		}
		instance.classList.add('ybpcxf-is-processing');

		window.fetch(config.ajaxUrl, {
			method: 'POST',
			credentials: 'same-origin',
			body: formData,
			headers: { 'X-Requested-With': 'XMLHttpRequest' }
		}).then(function (response) {
			return response.json();
		}).then(function (response) {
			if (!response || !response.success || !response.data) {
				throw new Error((response && response.data && response.data.message) || config.errorMessage || 'Request failed.');
			}
			var data = response.data;
			if (data.redirect) {
				window.location.assign(data.redirect);
				return;
			}

			var previousStage = getStage(instance);
			var nextStage = data.stage || 'input';
			applyStage(instance, nextStage, data.html || '', data.values || []);

			if (nextStage === 'confirm') {
				window.history.pushState(
					mergeHistoryState(makeHistoryPayload(instance, 'confirm', data.html || '', [], window.pageYOffset)),
					'',
					window.location.href
				);
				scrollToStage(instance);
			} else if (nextStage === 'thanks') {
				var thanksState = mergeHistoryState(makeHistoryPayload(instance, 'thanks', data.html || '', [], window.pageYOffset));
				if (previousStage === 'confirm') {
					window.history.replaceState(thanksState, '', window.location.href);
				} else {
					window.history.pushState(thanksState, '', window.location.href);
				}
				scrollToStage(instance);
			} else {
				var inputValues = collectFieldValues(instance);
				var inputState = makeHistoryPayload(instance, 'input', data.html || '', inputValues, window.pageYOffset);
				window.history.replaceState(mergeHistoryState(inputState), '', window.location.href);
				instances[getInstanceId(instance)] = instances[getInstanceId(instance)] || {};
				instances[getInstanceId(instance)].inputHtml = data.html || '';
				instances[getInstanceId(instance)].inputValues = inputValues;
			}
		}).catch(function (error) {
			var message = error && error.message ? error.message : (config.errorMessage || 'Request failed.');
			var notice = instance.querySelector('.ybpcxf-notice-error');
			if (!notice) {
				notice = document.createElement('div');
				notice.className = 'ybpcxf-notice ybpcxf-notice-error';
				notice.setAttribute('role', 'alert');
				var stageNode = getStageNode(instance);
				if (stageNode) {
					stageNode.insertBefore(notice, stageNode.firstChild);
				}
			}
			notice.textContent = message;
		}).finally(function () {
			instance.classList.remove('ybpcxf-is-processing');
			if (submitter && document.documentElement.contains(submitter)) {
				submitter.disabled = false;
			}
		});
		return true;
	}

	function initInstance(instance) {
		if (!instance || instance.getAttribute('data-ybpcxf-ready') === '1') {
			return;
		}
		instance.setAttribute('data-ybpcxf-ready', '1');
		prepareSignal(instance.querySelector('.ybpcxf-form'));
		hideVerificationNotice(instance);
		if (getStage(instance) === 'input' && !instance.querySelector('.ybpcxf-notice-error')) { renewSubmissionToken(instance); }
		var id = getInstanceId(instance);
		var stageNode = getStageNode(instance);
		instances[id] = {
			inputHtml: getStage(instance) === 'input' && stageNode ? historyHtml(stageNode) : '',
			inputValues: getStage(instance) === 'input' ? collectFieldValues(instance) : [],
			inputScrollY: window.pageYOffset
		};
		toggleDedicatedIntro(instance, getStage(instance));
	}

	function lockNativeSubmit(form, button) {
		nativeSubmitting.add(form);
		if (!button || !button.name) {
			return;
		}
		var action = document.createElement('input');
		action.type = 'hidden';
		action.name = button.name;
		action.value = button.value;
		action.setAttribute('data-ybpcxf-native-action', '');
		form.appendChild(action);
		button.disabled = true;
		button.setAttribute('data-ybpcxf-native-button', '');
	}

	window.addEventListener('pageshow', function (event) {
		if (!event.persisted) {
			return;
		}
		document.querySelectorAll('.ybpcxf-form').forEach(function (form) {
			nativeSubmitting.delete(form);
			form.querySelectorAll('[data-ybpcxf-native-button]').forEach(function (button) {
				button.disabled = false;
				button.removeAttribute('data-ybpcxf-native-button');
			});
			form.querySelectorAll('[data-ybpcxf-native-action]').forEach(function (field) { field.remove(); });
		});
	});

	document.addEventListener('submit', function (event) {
		var form = event.target.closest ? event.target.closest('.ybpcxf-form') : null;
		if (!form) {
			return;
		}
		if (event.defaultPrevented) { return; }
		if (nativeSubmitting.has(form) || form.closest('.ybpcxf-is-processing')) { event.preventDefault(); return; }
		prepareSignal(form);
		if (form.elements.ybpcxf_elapsed_ms && typeof observedForms.get(form) === 'number') {
			form.elements.ybpcxf_elapsed_ms.value = String(Math.floor(window.performance.now() - observedForms.get(form)));
		}
		if (verifyBeforeSubmit(event, form)) { return; }
		var handled = requestStage(form, event.submitter || null);
		if (handled) {
			event.preventDefault();
		} else {
			lockNativeSubmit(form, event.submitter || null);
		}
	});

	document.addEventListener('click', function (event) {
		var button = event.target.closest ? event.target.closest('[data-ybpcxf-back-to-input]') : null;
		if (!button) {
			return;
		}
		event.preventDefault();
		var instance = button.closest('.ybpcxf-instance');
		if (!instance) {
			return;
		}
		var currentState = window.history.state && window.history.state.ybpcxf;
		if (currentState && currentState.instanceId === getInstanceId(instance) && currentState.stage === 'thanks') {
			window.history.back();
			return;
		}
		if (restoreInputFallback(instance)) {
			return;
		}
		var returnUrl = button.getAttribute('data-return-url');
		if (returnUrl) {
			window.location.assign(returnUrl);
		}
	});

	window.addEventListener('popstate', function (event) {
		var state = event.state && event.state.ybpcxf;
		if (!state || !state.instanceId) {
			return;
		}
		var instance = document.querySelector('.ybpcxf-instance[data-instance-id="' + String(state.instanceId).replace(/"/g, '\\"') + '"]');
		if (!instance) {
			return;
		}
		var previousStage = getStage(instance);
		var targetStage = state.stage || 'input';
		var targetValues = state.values || [];

		/* After a completed send, Back returns to a fresh input form instead of
		 * restoring already-sent values or a consumed submission token. */
		if (previousStage === 'thanks' && targetStage === 'input') {
			targetValues = [];
			applyStage(instance, 'input', state.html || '', []);
			renewSubmissionToken(instance);
			var freshHtml = getStageNode(instance) ? getStageNode(instance).innerHTML : (state.html || '');
			var freshState = makeHistoryPayload(instance, 'input', freshHtml, [], typeof state.scrollY === 'number' ? state.scrollY : 0);
			window.history.replaceState(mergeHistoryState(freshState), '', window.location.href);
			instances[state.instanceId] = instances[state.instanceId] || {};
			instances[state.instanceId].inputHtml = freshHtml;
			instances[state.instanceId].inputValues = [];
			instances[state.instanceId].inputScrollY = typeof state.scrollY === 'number' ? state.scrollY : 0;
		} else {
			applyStage(instance, targetStage, state.html || '', targetValues);
		}

		if (targetStage === 'input') {
			instances[state.instanceId] = instances[state.instanceId] || {};
			if (!(previousStage === 'thanks')) {
				instances[state.instanceId].inputHtml = state.html || '';
				instances[state.instanceId].inputValues = targetValues;
				instances[state.instanceId].inputScrollY = typeof state.scrollY === 'number' ? state.scrollY : 0;
			}
			window.requestAnimationFrame(function () {
				window.scrollTo(0, typeof state.scrollY === 'number' ? state.scrollY : 0);
			});
		} else {
			scrollToStage(instance);
		}
	});

	function boot() {
		document.querySelectorAll('.ybpcxf-instance').forEach(initInstance);
	}

	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', boot);
	} else {
		boot();
	}
}());
