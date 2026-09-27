(function () {
	'use strict';

	function intAttr(node, name, fallback) {
		var value = parseInt(node.getAttribute(name), 10);
		return Number.isFinite(value) ? value : fallback;
	}

	function setExactGridPlacement(grid) {
		var cols = Math.max(1, intAttr(grid, 'data-ybpcxf-layout-width', 48));
		var rows = Math.max(1, intAttr(grid, 'data-ybpcxf-layout-height', 40));
		var style = window.getComputedStyle(grid);
		var fontSize = parseFloat(style.fontSize) || 16;
		var lineHeight = parseFloat(style.lineHeight);
		if (!Number.isFinite(lineHeight)) {
			lineHeight = fontSize * 1.5;
		}
		var rowUnit = lineHeight / 2;
		grid.style.maxWidth = (cols * fontSize) + 'px';
		grid.style.gridTemplateColumns = 'repeat(' + cols + ', minmax(0, 1fr))';
		grid.style.gridAutoRows = rowUnit + 'px';
		grid.style.minHeight = (rows * rowUnit) + 'px';
		grid.querySelectorAll('.ybpcxf-design-cell').forEach(function (cell) {
			var x = Math.max(0, intAttr(cell, 'data-ybpcxf-x', 0));
			var y = Math.max(0, intAttr(cell, 'data-ybpcxf-y', 0));
			var w = Math.max(1, intAttr(cell, 'data-ybpcxf-w', 1));
			var h = Math.max(1, intAttr(cell, 'data-ybpcxf-h', 1));
			cell.style.gridColumn = String(x + 1) + ' / span ' + String(w);
			cell.style.gridRow = String(y + 1) + ' / span ' + String(h);
		});
	}

	function requiredGridScale(grid) {
		var required = 0;
		grid.querySelectorAll('.ybpcxf-design-control-cell').forEach(function (cell) {
			var width = Math.max(1, intAttr(cell, 'data-ybpcxf-w', 1));
			var minWidth = Math.max(1, intAttr(cell, 'data-ybpcxf-min-w', 1));
			required = Math.max(required, Math.min(1, minWidth / width));
		});
		return required || 0.45;
	}

	function updateCompoundReflow(group) {
		var fields = group.querySelectorAll(':scope > .ybpcxf-design-field');
		group.style.setProperty('--ybpcxf-group-count', String(Math.max(1, fields.length)));
		var type = group.getAttribute('data-ybpcxf-group-type') || '';
		if (type !== 'phone_three' && type !== 'postal_two') {
			group.style.removeProperty('--ybpcxf-group-label-offset');
			return;
		}
		var label = group.querySelector(':scope > .ybpcxf-group-role-start > .ybpcxf-design-label-cell');
		var offset = label ? Math.ceil(label.getBoundingClientRect().height + 6) : 0;
		group.style.setProperty('--ybpcxf-group-label-offset', offset + 'px');
	}

	function updateLayout(grid) {
		if (!grid || !grid.isConnected) {
			return;
		}
		grid.classList.remove('is-ybpcxf-reflow');
		setExactGridPlacement(grid);
		var cols = Math.max(1, intAttr(grid, 'data-ybpcxf-layout-width', 48));
		var fontSize = parseFloat(window.getComputedStyle(grid).fontSize) || 16;
		var idealWidth = cols * fontSize;
		var availableWidth = grid.parentElement ? grid.parentElement.clientWidth : grid.clientWidth;
		var scale = idealWidth > 0 ? Math.min(1, availableWidth / idealWidth) : 1;
		var reflow = scale + 0.01 < requiredGridScale(grid);
		grid.classList.toggle('is-ybpcxf-reflow', reflow);
		grid.querySelectorAll(':scope > .ybpcxf-design-group').forEach(updateCompoundReflow);
	}

	function fieldTabTargets(field) {
		return Array.prototype.slice.call(field.querySelectorAll('input:not([type="hidden"]):not([disabled]):not([tabindex="-1"]), textarea:not([disabled]):not([tabindex="-1"]), select:not([disabled]):not([tabindex="-1"])'));
	}

	function orderedFormTargets(form) {
		var entries = [];
		form.querySelectorAll('.ybpcxf-design-field[data-ybpcxf-tab-order]').forEach(function (field, fieldIndex) {
			var order = Math.max(0, intAttr(field, 'data-ybpcxf-tab-order', 0));
			fieldTabTargets(field).forEach(function (target, targetIndex) {
				entries.push({ target: target, order: order, fieldIndex: fieldIndex, targetIndex: targetIndex });
			});
		});
		entries.sort(function (a, b) {
			if (a.order && b.order && a.order !== b.order) { return a.order - b.order; }
			if (a.order && !b.order) { return -1; }
			if (!a.order && b.order) { return 1; }
			if (a.fieldIndex !== b.fieldIndex) { return a.fieldIndex - b.fieldIndex; }
			return a.targetIndex - b.targetIndex;
		});
		return entries;
	}

	function init(root) {
		var scope = root && root.querySelectorAll ? root : document;
		scope.querySelectorAll('.ybpcxf-design-grid').forEach(function (grid) {
			updateLayout(grid);
			if (!grid._ybpcxfLayoutObserver && window.ResizeObserver) {
				grid._ybpcxfLayoutObserver = new ResizeObserver(function () { updateLayout(grid); });
				grid._ybpcxfLayoutObserver.observe(grid.parentElement || grid);
			}
		});
	}

	document.addEventListener('keydown', function (event) {
		if (event.key !== 'Tab' || event.altKey || event.ctrlKey || event.metaKey) { return; }
		var form = event.target.closest ? event.target.closest('.ybpcxf-form-v2') : null;
		if (!form) { return; }
		var entries = orderedFormTargets(form);
		var current = entries.findIndex(function (entry) { return entry.target === event.target; });
		if (current === -1) { return; }
		var next = event.shiftKey ? current - 1 : current + 1;
		if (next < 0 || next >= entries.length) { return; }
		event.preventDefault();
		entries[next].target.focus();
	});

	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', function () { init(document); });
	} else {
		init(document);
	}

	if (window.MutationObserver) {
		new MutationObserver(function (mutations) {
			mutations.forEach(function (mutation) {
				mutation.addedNodes.forEach(function (node) {
					if (node.nodeType !== 1) { return; }
					if (node.matches && node.matches('.ybpcxf-design-grid')) { updateLayout(node); }
					init(node);
				});
			});
		}).observe(document.documentElement, { childList: true, subtree: true });
	}

	window.addEventListener('resize', function () {
		if (!window.ResizeObserver) { init(document); }
	});
}());
