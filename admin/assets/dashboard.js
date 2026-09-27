(function ($) {
	'use strict';

	var trashSelectionAnchor = null;
	var deleteAction = null;
	var deleteDialogPreviousFocus = null;

	function copyShortcode(button) {
		var shortcode = button.getAttribute('data-shortcode') || '';
		if (!shortcode) {
			return;
		}
		var original = button.textContent;
		var done = function () {
			button.textContent = button.getAttribute('data-copied-label') || 'Copied';
			window.setTimeout(function () {
				button.textContent = original;
			}, 1400);
		};

		if (navigator.clipboard && navigator.clipboard.writeText) {
			navigator.clipboard.writeText(shortcode).then(done).catch(function () {});
			return;
		}

		var textarea = document.createElement('textarea');
		textarea.value = shortcode;
		textarea.setAttribute('readonly', 'readonly');
		textarea.style.position = 'fixed';
		textarea.style.opacity = '0';
		document.body.appendChild(textarea);
		textarea.select();
		try {
			document.execCommand('copy');
			done();
		} catch (e) {
			// Copy is optional; the shortcode remains visible.
		}
		document.body.removeChild(textarea);
	}

	function currentOrder($grid) {
		return $grid.children('.ybpcxf-sortable-card').map(function () {
			return parseInt($(this).attr('data-form-id'), 10) || 0;
		}).get().filter(Boolean);
	}

	function saveOrder($grid) {
		if (!window.YBPCXF_DASHBOARD || !YBPCXF_DASHBOARD.ajaxUrl) {
			return;
		}
		$.post(YBPCXF_DASHBOARD.ajaxUrl, {
			action: 'ybpcxf_reorder_forms',
			nonce: YBPCXF_DASHBOARD.nonce,
			order: currentOrder($grid)
		}).fail(function () {
			if (YBPCXF_DASHBOARD.reorderError) {
				window.alert(YBPCXF_DASHBOARD.reorderError);
			}
		});
	}

	function updateTrashCount(count) {
		var $trash = $('.ybpcxf-trash-drop');
		count = Math.max(0, parseInt(count, 10) || 0);
		$trash.attr('data-trash-count', count);
		var template = (window.YBPCXF_DASHBOARD && YBPCXF_DASHBOARD.trashLabel) ? YBPCXF_DASHBOARD.trashLabel : 'Trash (%d)';
		$trash.find('strong').first().text(template.replace('%d', count));
	}

	function trashCard($card, $grid) {
		if (!$card || !$card.length || !window.YBPCXF_DASHBOARD) {
			return;
		}
		if (!window.confirm(YBPCXF_DASHBOARD.confirmTrash || 'Move this form to the Trash?')) {
			if ($grid && $grid.hasClass('ui-sortable')) {
				$grid.sortable('cancel');
			}
			return;
		}
		var postId = parseInt($card.attr('data-form-id'), 10) || 0;
		if (!postId) {
			return;
		}
		$card.addClass('is-processing');
		$.post(YBPCXF_DASHBOARD.ajaxUrl, {
			action: 'ybpcxf_trash_form',
			nonce: YBPCXF_DASHBOARD.nonce,
			post_id: postId
		}).done(function (response) {
			if (!response || !response.success) {
				$card.removeClass('is-processing');
				return;
			}
			$card.fadeOut(160, function () {
				$card.remove();
				if ($grid) {
					saveOrder($grid);
				}
			});
			if (response.data && typeof response.data.trashCount !== 'undefined') {
				updateTrashCount(response.data.trashCount);
			}
		}).fail(function () {
			$card.removeClass('is-processing');
		});
	}

	function trashCards() {
		return $('.ybpcxf-trash-grid .ybpcxf-trash-card');
	}

	function setTrashCardSelected($card, selected) {
		$card.toggleClass('is-selected', !!selected);
	}

	function selectedTrashIds() {
		return trashCards().filter('.is-selected').map(function () {
			return parseInt($(this).attr('data-form-id'), 10) || 0;
		}).get().filter(Boolean);
	}

	function refreshTrashSelectionToolbar() {
		var ids = selectedTrashIds();
		var $toolbar = $('.ybpcxf-trash-selection-toolbar');
		if (!$toolbar.length) {
			return;
		}
		if (!ids.length) {
			$toolbar.prop('hidden', true);
			return;
		}
		var template = (window.YBPCXF_DASHBOARD && YBPCXF_DASHBOARD.selectedLabel) ? YBPCXF_DASHBOARD.selectedLabel : '%d selected';
		$toolbar.find('.ybpcxf-trash-selection-count').text(template.replace('%d', ids.length));
		$toolbar.prop('hidden', false);
	}

	function clearTrashSelection() {
		trashCards().each(function () {
			setTrashCardSelected($(this), false);
		});
		trashSelectionAnchor = null;
		refreshTrashSelectionToolbar();
	}

	function selectTrashCard($card, event) {
		var index = parseInt($card.attr('data-trash-index'), 10);
		if (!Number.isFinite(index)) {
			return;
		}
		var additive = !!(event.ctrlKey || event.metaKey);
		var range = !!event.shiftKey;
		var $cards = trashCards();

		if (range && trashSelectionAnchor !== null) {
			if (!additive) {
				$cards.each(function () {
					setTrashCardSelected($(this), false);
				});
			}
			var start = Math.min(trashSelectionAnchor, index);
			var end = Math.max(trashSelectionAnchor, index);
			$cards.each(function () {
				var $item = $(this);
				var itemIndex = parseInt($item.attr('data-trash-index'), 10);
				if (itemIndex >= start && itemIndex <= end) {
					setTrashCardSelected($item, true);
				}
			});
		} else if (additive) {
			setTrashCardSelected($card, !$card.hasClass('is-selected'));
			trashSelectionAnchor = index;
		} else {
			$cards.each(function () {
				setTrashCardSelected($(this), false);
			});
			setTrashCardSelected($card, true);
			trashSelectionAnchor = index;
		}
		refreshTrashSelectionToolbar();
	}

	function maybeDeleteJoke() {
		if (!window.YBPCXF_DASHBOARD || !Array.isArray(YBPCXF_DASHBOARD.jokes) || !YBPCXF_DASHBOARD.jokes.length) {
			return '';
		}
		// The chance itself changes every time. Average appearance rate is about two percent.
		var appearanceChance = Math.random() * 0.04;
		if (Math.random() >= appearanceChance) {
			return '';
		}
		return YBPCXF_DASHBOARD.jokes[Math.floor(Math.random() * YBPCXF_DASHBOARD.jokes.length)] || '';
	}

	function openDeleteDialog(detail, callback) {
		var $backdrop = $('.ybpcxf-delete-dialog-backdrop');
		if (!$backdrop.length) {
			if (window.confirm(detail || 'Delete permanently?')) {
				callback();
			}
			return;
		}
		deleteAction = callback;
		deleteDialogPreviousFocus = document.activeElement;
		$backdrop.find('.ybpcxf-delete-dialog-detail').text(detail || '');
		var joke = maybeDeleteJoke();
		var $joke = $backdrop.find('.ybpcxf-delete-dialog-joke');
		$joke.text(joke).prop('hidden', !joke);
		$backdrop.prop('hidden', false);
		$('body').addClass('ybpcxf-delete-dialog-open');
		window.setTimeout(function () {
			$backdrop.find('.ybpcxf-delete-dialog-cancel').trigger('focus');
		}, 0);
	}

	function closeDeleteDialog() {
		var $backdrop = $('.ybpcxf-delete-dialog-backdrop');
		$backdrop.prop('hidden', true);
		$('body').removeClass('ybpcxf-delete-dialog-open');
		$backdrop.find('.ybpcxf-delete-dialog-joke').text('').prop('hidden', true);
		deleteAction = null;
		if (deleteDialogPreviousFocus && typeof deleteDialogPreviousFocus.focus === 'function') {
			deleteDialogPreviousFocus.focus();
		}
		deleteDialogPreviousFocus = null;
	}

	function performTrashAjax(action, ids) {
		if (!window.YBPCXF_DASHBOARD || !YBPCXF_DASHBOARD.ajaxUrl) {
			return;
		}
		var data = {
			action: action,
			nonce: YBPCXF_DASHBOARD.nonce
		};
		if (Array.isArray(ids)) {
			data.post_ids = ids;
		}
		$('.ybpcxf-trash-selection-toolbar, .ybpcxf-empty-trash-card').addClass('is-processing');
		$.post(YBPCXF_DASHBOARD.ajaxUrl, data).done(function (response) {
			if (!response || !response.success) {
				window.alert((response && response.data && response.data.message) || YBPCXF_DASHBOARD.bulkActionError || 'The operation could not be completed.');
				$('.ybpcxf-trash-selection-toolbar, .ybpcxf-empty-trash-card').removeClass('is-processing');
				return;
			}
			window.location.reload();
		}).fail(function () {
			window.alert(YBPCXF_DASHBOARD.bulkActionError || 'The operation could not be completed.');
			$('.ybpcxf-trash-selection-toolbar, .ybpcxf-empty-trash-card').removeClass('is-processing');
		});
	}

	$(function () {
		var $grid = $('.ybpcxf-forms-grid[data-view="active"]');
		var $trash = $('.ybpcxf-trash-drop');

		if ($grid.length && $.fn.sortable) {
			$grid.sortable({
				items: '> .ybpcxf-sortable-card',
				distance: 5,
				cancel: 'a, button, input, textarea, select, code',
				placeholder: 'ybpcxf-dashboard-sort-placeholder',
				forcePlaceholderSize: true,
				tolerance: 'pointer',
				start: function (event, ui) {
					ui.item.addClass('is-dragging');
					$('body').addClass('ybpcxf-dashboard-is-dragging');
				},
				stop: function (event, ui) {
					ui.item.removeClass('is-dragging');
					$('body').removeClass('ybpcxf-dashboard-is-dragging');
				},
				update: function () {
					saveOrder($grid);
				}
			});
		}

		if ($trash.length && $grid.length && $.fn.droppable) {
			$trash.droppable({
				accept: '.ybpcxf-sortable-card',
				tolerance: 'pointer',
				hoverClass: 'is-drop-target',
				drop: function (event, ui) {
					trashCard(ui.draggable, $grid);
				}
			});
		}

		$(document).on('click', '.ybpcxf-trash-link', function (event) {
			if (!window.confirm((window.YBPCXF_DASHBOARD && YBPCXF_DASHBOARD.confirmTrash) || 'Move this form to the Trash?')) {
				event.preventDefault();
			}
		});

		$(document).on('click', '.ybpcxf-trash-card', function (event) {
			if ($(event.target).closest('a, button, input, textarea, select, code').length) {
				return;
			}
			selectTrashCard($(this), event);
		});

		$(document).on('keydown', '.ybpcxf-trash-card', function (event) {
			if (event.key !== ' ' && event.key !== 'Enter') {
				return;
			}
			if ($(event.target).closest('a, button, input, textarea, select').length) {
				return;
			}
			event.preventDefault();
			selectTrashCard($(this), event);
		});

		$(document).on('click', '.ybpcxf-trash-grid', function (event) {
			if (event.target === this) {
				clearTrashSelection();
			}
		});

		$(document).on('click', '.ybpcxf-clear-trash-selection', function () {
			clearTrashSelection();
		});

		$(document).on('click', '.ybpcxf-bulk-restore', function () {
			var ids = selectedTrashIds();
			if (ids.length) {
				performTrashAjax('ybpcxf_restore_forms', ids);
			}
		});

		$(document).on('click', '.ybpcxf-bulk-delete', function () {
			var ids = selectedTrashIds();
			if (!ids.length) {
				return;
			}
			var template = YBPCXF_DASHBOARD.deleteManyDetail || '%d selected forms will be permanently deleted.';
			openDeleteDialog(template.replace('%d', ids.length), function () {
				performTrashAjax('ybpcxf_delete_forms_permanently', ids);
			});
		});

		$(document).on('click', '.ybpcxf-empty-trash-card', function () {
			var count = trashCards().length;
			if (!count) {
				return;
			}
			var template = YBPCXF_DASHBOARD.emptyTrashDetail || 'All %d forms in the Trash will be permanently deleted.';
			openDeleteDialog(template.replace('%d', count), function () {
				performTrashAjax('ybpcxf_empty_trash');
			});
		});

		$(document).on('click', '.ybpcxf-delete-permanently', function (event) {
			event.preventDefault();
			var href = this.href;
			openDeleteDialog(YBPCXF_DASHBOARD.deleteOneDetail || 'This form will be permanently deleted.', function () {
				window.location.href = href;
			});
		});

		$(document).on('click', '.ybpcxf-delete-dialog-cancel', function () {
			closeDeleteDialog();
		});

		$(document).on('click', '.ybpcxf-delete-dialog-confirm', function () {
			var action = deleteAction;
			closeDeleteDialog();
			if (typeof action === 'function') {
				action();
			}
		});

		$(document).on('click', '.ybpcxf-delete-dialog-backdrop', function (event) {
			if (event.target === this) {
				closeDeleteDialog();
			}
		});

		$(document).on('keydown', function (event) {
			var $backdrop = $('.ybpcxf-delete-dialog-backdrop');
			if ($backdrop.prop('hidden')) {
				return;
			}
			if (event.key === 'Escape') {
				closeDeleteDialog();
				return;
			}
			if (event.key === 'Tab') {
				var $focusable = $backdrop.find('button:visible, a[href]:visible, input:visible, select:visible, textarea:visible');
				if (!$focusable.length) {
					return;
				}
				var first = $focusable.get(0);
				var last = $focusable.get($focusable.length - 1);
				if (event.shiftKey && document.activeElement === first) {
					event.preventDefault();
					last.focus();
				} else if (!event.shiftKey && document.activeElement === last) {
					event.preventDefault();
					first.focus();
				}
			}
		});
	});

	document.addEventListener('click', function (event) {
		var button = event.target.closest('.ybpcxf-copy-shortcode');
		if (button) {
			copyShortcode(button);
		}
	});
}(jQuery));
