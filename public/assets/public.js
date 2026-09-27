(function () {
	'use strict';

	var config = window.YBPCXF_PUBLIC || {};
	var instances = {};

	function getInstanceId(instance) {
		return instance ? (instance.getAttribute('data-instance-id') || '') : '';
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
			if (!control.name || control.name.indexOf('ybpcxf_field[') !== 0) {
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
			stageNode.innerHTML,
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
		instances[id].inputHtml = stageNode.innerHTML;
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
		var id = getInstanceId(instance);
		var stageNode = getStageNode(instance);
		instances[id] = {
			inputHtml: getStage(instance) === 'input' && stageNode ? stageNode.innerHTML : '',
			inputValues: getStage(instance) === 'input' ? collectFieldValues(instance) : [],
			inputScrollY: window.pageYOffset
		};
		toggleDedicatedIntro(instance, getStage(instance));
	}

	document.addEventListener('submit', function (event) {
		var form = event.target.closest ? event.target.closest('.ybpcxf-form') : null;
		if (!form) {
			return;
		}
		var handled = requestStage(form, event.submitter || null);
		if (handled) {
			event.preventDefault();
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
