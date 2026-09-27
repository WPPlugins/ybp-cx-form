(function ($) {
	'use strict';

	var $fields = $('#ybpcxf-fields');
	var $properties = $('#ybpcxf-properties-form');
	var $propertiesEmpty = $('#ybpcxf-properties-empty');
	var $selected = $();
	var lastMailTarget = null;
	var paletteAnchor = null;
	var suppressPaletteClick = false;
	var pendingPaletteSingleSelect = null;
	var sortableStartRow = [];
	var dragHorizontalMode = false;
	var activePaletteDrag = null;
	var activePaletteDefinitions = [];

	function nextIndex() {
		return 'n' + Date.now() + Math.floor(Math.random() * 10000);
	}

	function nextFieldKey() {
		return 'field_' + Date.now() + Math.floor(Math.random() * 100000);
	}

	function getTypeConfig(type) {
		return (YBPCXF_ADMIN.fieldTypes && YBPCXF_ADMIN.fieldTypes[type]) ? YBPCXF_ADMIN.fieldTypes[type] : {};
	}

	function hiddenValue($item, selector, value) {
		var $input = $item.find(selector).first();
		if (arguments.length === 3) {
			$input.val(value);
		}
		return $input.val() || '';
	}

	function isInputType(type) {
		return !!getTypeConfig(type).input;
	}

	function previewControlText(type, content) {
		if (type === 'heading') {
			return getTypeConfig(type).label || 'Heading';
		}
		if (type === 'paragraph') {
			return (content || '').replace(/<[^>]*>/g, '').trim() || (getTypeConfig(type).label || 'Text');
		}
		if (type === 'divider') {
			return '────────────';
		}
		if (type === 'rowbreak') {
			return getTypeConfig(type).label || 'New row';
		}
		if (type === 'radio' || type === 'checkboxes') {
			return '○  Choice　○  Choice';
		}
		if (type === 'select') {
			return '▼ Select';
		}
		if (type === 'textarea') {
			return getTypeConfig(type).label || 'Textarea';
		}
		if (type === 'acceptance') {
			return '□ ' + (getTypeConfig(type).label || 'Acceptance');
		}
		return '────────────';
	}

	function updatePreview($item) {
		var type = hiddenValue($item, '.ybpcxf-field-type');
		var label = hiddenValue($item, '.ybpcxf-field-label');
		var required = hiddenValue($item, '.ybpcxf-field-required') === '1';
		var width = hiddenValue($item, '.ybpcxf-field-width') || '100';
		var labelPosition = hiddenValue($item, '.ybpcxf-field-label-position') || 'top';
		var content = $item.find('.ybpcxf-field-content').val() || '';
		var typeLabel = getTypeConfig(type).label || type;
		var displayLabel = label || typeLabel;

		$item.removeClass('ybpcxf-canvas-width-100 ybpcxf-canvas-width-75 ybpcxf-canvas-width-66 ybpcxf-canvas-width-50 ybpcxf-canvas-width-33 ybpcxf-canvas-width-25').addClass('ybpcxf-canvas-width-' + width);
		$item.toggleClass('ybpcxf-rowbreak-item', type === 'rowbreak');
		$item.find('.ybpcxf-field-preview').removeClass('ybpcxf-preview-label-top ybpcxf-preview-label-left ybpcxf-preview-label-hidden').addClass('ybpcxf-preview-label-' + labelPosition);
		$item.find('.ybpcxf-preview-label').text(displayLabel).append(required && isInputType(type) ? $('<span>', {'class': 'ybpcxf-preview-required', text: ' *'}) : '');
		$item.find('.ybpcxf-preview-control').attr('data-ybpcxf-preview-type', type).text(previewControlText(type, content));
	}

	function refreshPropertyVisibility() {
		if (!$selected.length) {
			return;
		}
		var type = hiddenValue($selected, '.ybpcxf-field-type');
		var config = getTypeConfig(type);
		var input = !!config.input;
		var locked = $selected.attr('data-type-locked') === '1';

		$('#ybpcxf-prop-type').prop('disabled', locked);
		$('.ybpcxf-prop-label-wrap').toggle(type !== 'divider' && type !== 'rowbreak');
		$('.ybpcxf-prop-label-position-wrap').toggle(input && type !== 'acceptance');
		$('.ybpcxf-prop-width-wrap').toggle(type !== 'rowbreak');
		$('.ybpcxf-prop-required-wrap').toggle(input);
		$('.ybpcxf-prop-placeholder-wrap').toggle(['text', 'email', 'tel', 'url', 'number', 'date', 'textarea'].indexOf(type) !== -1);
		$('.ybpcxf-prop-description-wrap').toggle(input);
		$('.ybpcxf-prop-choices-wrap').toggle(!!config.choices);
		$('.ybpcxf-prop-content-wrap').toggle(!!config.content);
		$('#ybpcxf-prop-remove').toggle($selected.attr('data-removable') === '1');
	}

	function selectItem($item) {
		if (!$item || !$item.length) {
			$selected = $();
			$fields.find('.ybpcxf-field-item').removeClass('is-selected');
			$properties.prop('hidden', true);
			$propertiesEmpty.prop('hidden', false);
			return;
		}

		$selected = $item;
		$fields.find('.ybpcxf-field-item').removeClass('is-selected');
		$item.addClass('is-selected');
		$propertiesEmpty.prop('hidden', true);
		$properties.prop('hidden', false);

		$('#ybpcxf-prop-type').val(hiddenValue($item, '.ybpcxf-field-type'));
		$('#ybpcxf-prop-label').val(hiddenValue($item, '.ybpcxf-field-label'));
		$('#ybpcxf-prop-label-position').val(hiddenValue($item, '.ybpcxf-field-label-position') || 'top');
		$('#ybpcxf-prop-width').val(hiddenValue($item, '.ybpcxf-field-width') || '100');
		$('#ybpcxf-prop-required').prop('checked', hiddenValue($item, '.ybpcxf-field-required') === '1');
		$('#ybpcxf-prop-placeholder').val(hiddenValue($item, '.ybpcxf-field-placeholder'));
		$('#ybpcxf-prop-description').val(hiddenValue($item, '.ybpcxf-field-description'));
		$('#ybpcxf-prop-choices').val($item.find('.ybpcxf-field-choices').val() || '');
		$('#ybpcxf-prop-content').val($item.find('.ybpcxf-field-content').val() || '');
		refreshPropertyVisibility();
	}

	function setSelectedProperty(selector, value) {
		if (!$selected.length) {
			return;
		}
		hiddenValue($selected, selector, value);
		updatePreview($selected);
		if (selector === '.ybpcxf-field-label-position' || selector === '.ybpcxf-field-width') {
			refreshDropTargets();
		}
	}

	function createItem(definition) {
		definition = definition || {};
		var template = $('#ybpcxf-field-template').html();
		var index = nextIndex();
		var $item = $(template.replace(/__INDEX__/g, index));
		var type = definition.type || 'text';
		var key = definition.key || (isInputType(type) ? nextFieldKey() : '');
		var isLocked = !!(definition.standard || definition.library_id);
		var removable = !definition.standard;

		hiddenValue($item, '.ybpcxf-field-standard', definition.standard || '');
		hiddenValue($item, '.ybpcxf-field-library-id', definition.library_id || '');
		hiddenValue($item, '.ybpcxf-field-key', key);
		hiddenValue($item, '.ybpcxf-field-type', type);
		hiddenValue($item, '.ybpcxf-field-label', definition.label || '');
		hiddenValue($item, '.ybpcxf-field-label-position', definition.label_position || 'top');
		hiddenValue($item, '.ybpcxf-field-width', definition.width || '100');
		hiddenValue($item, '.ybpcxf-field-placeholder', definition.placeholder || '');
		hiddenValue($item, '.ybpcxf-field-description', definition.description || '');
		hiddenValue($item, '.ybpcxf-field-required', definition.required ? '1' : '0');
		$item.find('.ybpcxf-field-choices').val(definition.choices || '');
		$item.find('.ybpcxf-field-content').val(definition.content || '');
		$item.attr('data-type-locked', isLocked ? '1' : '0');
		$item.attr('data-removable', removable ? '1' : '0');
		updatePreview($item);
		return $item;
	}

	function addDefinition(definition, $before, insertAfterSelected) {
		var $item = createItem(definition);
		if ($before && $before.length) {
			$before.before($item);
		} else if (insertAfterSelected !== false && $selected.length && $.contains($fields[0], $selected[0])) {
			$selected.after($item);
		} else {
			$fields.append($item);
		}
		updatePreview($item);
		selectItem($item);
		rebuildAllDynamicUI();
		refreshDropTargets();
		return $item;
	}

	function paletteDefinition($source) {
		if (!$source || !$source.length || $source.prop('disabled')) {
			return null;
		}
		if ($source.data('kind') === 'library') {
			var libraryId = $source.data('library-id');
			var library = YBPCXF_ADMIN.fieldLibrary || {};
			if (!library[libraryId]) {
				return null;
			}
			if ($fields.find('.ybpcxf-field-library-id').filter(function () { return $(this).val() === libraryId; }).length) {
				return null;
			}
			return $.extend({}, library[libraryId], {library_id: libraryId});
		}
		if ($source.data('kind') === 'type') {
			var type = $source.data('field-type');
			var config = getTypeConfig(type);
			return {
				type: type,
				key: config.input ? nextFieldKey() : '',
				label: config.input ? (config.label || '') : '',
				label_position: 'top',
				width: '100',
				required: 0
			};
		}
		return null;
	}

	function paletteItems() {
		return $('.ybpcxf-palette-item:visible').filter(function () {
			return !$(this).prop('disabled');
		});
	}

	function selectedPaletteItems() {
		return $('.ybpcxf-palette-item.is-palette-selected').filter(function () {
			return !$(this).prop('disabled') && $(this).is(':visible');
		});
	}

	function clearPaletteSelection() {
		$('.ybpcxf-palette-item').removeClass('is-palette-selected').attr('aria-pressed', 'false');
	}

	function selectPaletteItem($item, event) {
		if (!$item.length || $item.prop('disabled')) {
			return;
		}
		var items = paletteItems().toArray();
		var index = items.indexOf($item[0]);
		if (index === -1) {
			return;
		}

		if (event && event.shiftKey && paletteAnchor !== null && paletteAnchor >= 0 && paletteAnchor < items.length) {
			if (!(event.ctrlKey || event.metaKey)) {
				clearPaletteSelection();
			}
			var from = Math.min(paletteAnchor, index);
			var to = Math.max(paletteAnchor, index);
			for (var i = from; i <= to; i++) {
				$(items[i]).addClass('is-palette-selected').attr('aria-pressed', 'true');
			}
			return;
		}

		if (event && (event.ctrlKey || event.metaKey)) {
			var selected = $item.hasClass('is-palette-selected');
			$item.toggleClass('is-palette-selected', !selected).attr('aria-pressed', selected ? 'false' : 'true');
			paletteAnchor = index;
			return;
		}

		clearPaletteSelection();
		$item.addClass('is-palette-selected').attr('aria-pressed', 'true');
		paletteAnchor = index;
	}

	function preparePaletteDragSelection($source) {
		if (!$source.length || $source.prop('disabled')) {
			return;
		}
		if (!$source.hasClass('is-palette-selected')) {
			clearPaletteSelection();
			$source.addClass('is-palette-selected').attr('aria-pressed', 'true');
			paletteAnchor = paletteItems().toArray().indexOf($source[0]);
		}
	}

	function paletteDragSources($source) {
		preparePaletteDragSelection($source);
		var $selectedSources = selectedPaletteItems();
		return $selectedSources.length ? $selectedSources : $source;
	}

	function paletteDefinitionsForDrag($source) {
		var definitions = [];
		paletteDragSources($source).each(function () {
			var definition = paletteDefinition($(this));
			if (definition) {
				definitions.push(definition);
			}
		});
		return definitions;
	}

	function activeDefinitionsFor($source) {
		if (activePaletteDrag && $source && $source.length && activePaletteDrag[0] === $source[0] && activePaletteDefinitions.length) {
			return activePaletteDefinitions.map(function (definition) { return $.extend({}, definition); });
		}
		return paletteDefinitionsForDrag($source);
	}

	function insertPaletteDefinitions($source, $before, width, horizontal) {
		var definitions = activeDefinitionsFor($source);
		var added = [];
		if (!definitions.length) {
			return added;
		}
		horizontal = !!horizontal && definitions.length > 1 && definitions.length <= 4;
		var itemWidth = horizontal ? widthForColumns(definitions.length) : '100';
		definitions.forEach(function (definition) {
			definition.width = definitions.length > 1 ? itemWidth : String(width || definition.width || '100');
			var $item = addDefinition(definition, $before, false);
			if ($item && $item.length) {
				added.push($item);
			}
		});
		if (horizontal && added.length) {
			equalizeRow(added);
		}
		return added;
	}

	function widthForColumns(columns) {
		return ({1: '100', 2: '50', 3: '33', 4: '25'})[columns] || '100';
	}

	function widthUnits(width) {
		return ({'100': 12, '75': 9, '66': 8, '50': 6, '33': 4, '25': 3})[String(width)] || 12;
	}

	function layoutRows() {
		var rows = [];
		var row = [];
		var units = 0;
		$fields.children('.ybpcxf-field-item').each(function () {
			var $item = $(this);
			var type = hiddenValue($item, '.ybpcxf-field-type');
			if (type === 'rowbreak') {
				if (row.length) {
					rows.push(row);
				}
				row = [];
				units = 0;
				return;
			}
			var itemUnits = widthUnits(hiddenValue($item, '.ybpcxf-field-width') || '100');
			if (row.length && units + itemUnits > 12) {
				rows.push(row);
				row = [];
				units = 0;
			}
			row.push($item);
			units += itemUnits;
			if (units >= 12) {
				rows.push(row);
				row = [];
				units = 0;
			}
		});
		if (row.length) {
			rows.push(row);
		}
		return rows;
	}

	function rowForItem($item) {
		var result = [];
		layoutRows().some(function (row) {
			var found = row.some(function ($candidate) {
				return $candidate[0] === $item[0];
			});
			if (found) {
				result = row;
			}
			return found;
		});
		return result;
	}

	function setItemWidth($item, width) {
		if (!$item || !$item.length) {
			return;
		}
		hiddenValue($item, '.ybpcxf-field-width', String(width));
		updatePreview($item);
	}

	function equalizeRow(row) {
		row = (row || []).filter(function ($item) {
			return $item && $item.length && $.contains($fields[0], $item[0]) && hiddenValue($item, '.ybpcxf-field-type') !== 'rowbreak';
		});
		if (!row.length || row.length > 4) {
			return;
		}
		var width = widthForColumns(row.length);
		row.forEach(function ($item) {
			setItemWidth($item, width);
		});
	}

	function refreshPreviewLabelAlignment() {
		if (!$fields.length) {
			return;
		}
		$fields.find('.ybpcxf-field-preview').removeClass('ybpcxf-preview-reserve-left ybpcxf-preview-reserve-top');
		layoutRows().forEach(function (row) {
			var hasLeft = false;
			var hasTop = false;
			row.forEach(function ($item) {
				var type = hiddenValue($item, '.ybpcxf-field-type');
				var position = hiddenValue($item, '.ybpcxf-field-label-position') || 'top';
				if (!isInputType(type)) {
					return;
				}
				hasLeft = hasLeft || position === 'left';
				hasTop = hasTop || position === 'top';
			});
			row.forEach(function ($item) {
				var type = hiddenValue($item, '.ybpcxf-field-type');
				var position = hiddenValue($item, '.ybpcxf-field-label-position') || 'top';
				if (!isInputType(type) || position !== 'hidden') {
					return;
				}
				var $preview = $item.find('.ybpcxf-field-preview');
				if (hasLeft) {
					$preview.addClass('ybpcxf-preview-reserve-left');
				} else if (hasTop) {
					$preview.addClass('ybpcxf-preview-reserve-top');
				}
			});
		});
	}


	function refreshInsertionZones() {
		if (!$fields.length) {
			return;
		}
		$fields.children('.ybpcxf-insert-zone').remove();
		$fields.find('.ybpcxf-side-drop').remove();

		var rows = layoutRows();
		if (!rows.length) {
			$fields.append($('<div>', {
				'class': 'ybpcxf-insert-zone',
				'data-position': 'end',
				text: (YBPCXF_ADMIN.dropNewRow || YBPCXF_ADMIN.dropHere || 'Drop a field here')
			}));
			return;
		}

		rows.forEach(function (row) {
			var $first = row[0];
			$('<div>', {
				'class': 'ybpcxf-insert-zone',
				text: (YBPCXF_ADMIN.dropNewRow || YBPCXF_ADMIN.insertHere || 'Insert here')
			}).insertBefore($first);

			// One drop target per real column boundary: left edge, each gap, right edge.
			// Keep them on four-column rows too so existing columns can still be reordered;
			// accept() blocks adding a fifth item.
			$first.css('position', 'relative');
			$('<div>', {
				'class': 'ybpcxf-side-drop ybpcxf-side-drop-left-edge',
				'data-side': 'before',
				'title': (YBPCXF_ADMIN.dropSameRow || '')
			}).appendTo($first);
			row.forEach(function ($item) {
				$item.css('position', 'relative');
				$('<div>', {
					'class': 'ybpcxf-side-drop ybpcxf-side-drop-after',
					'data-side': 'after',
					'title': (YBPCXF_ADMIN.dropSameRow || '')
				}).appendTo($item);
			});
		});

		$fields.append($('<div>', {
			'class': 'ybpcxf-insert-zone',
			'data-position': 'end',
			text: (YBPCXF_ADMIN.dropNewRow || YBPCXF_ADMIN.insertHere || 'Insert here')
		}));
	}

	function paletteDragCount($draggable) {
		if (!$draggable || !$draggable.length || !$draggable.hasClass('ybpcxf-palette-item')) {
			return 0;
		}
		return activeDefinitionsFor($draggable).length;
	}

	function paletteDragHasRowbreak($draggable) {
		if (!$draggable || !$draggable.length || !$draggable.hasClass('ybpcxf-palette-item')) {
			return false;
		}
		return activeDefinitionsFor($draggable).some(function (definition) {
			return definition.type === 'rowbreak';
		});
	}

	function isExistingFieldDrag($draggable) {
		return $draggable.hasClass('ybpcxf-field-item') && $.contains($fields[0], $draggable[0]);
	}

	function sourceRowFromStart($moving) {
		return sortableStartRow.filter(function (node) {
			return node !== $moving[0] && $.contains($fields[0], node);
		}).map(function (node) { return $(node); });
	}

	function moveExistingToNewRow($moving, $before) {
		var sourceRemaining = sourceRowFromStart($moving);
		if ($before && $before.length) {
			$moving.insertBefore($before);
		} else {
			$fields.append($moving);
		}
		setItemWidth($moving, '100');
		equalizeRow(sourceRemaining);
		$moving.data('ybpcxf-explicit-drop', true);
		selectItem($moving);
	}

	function moveExistingToSide($moving, $target, side) {
		var targetRow = rowForItem($target).filter(function ($item) { return $item[0] !== $moving[0]; });
		var sourceRemaining = sourceRowFromStart($moving);
		if (targetRow.length >= 4) {
			return;
		}
		var targetIndex = targetRow.map(function ($item) { return $item[0]; }).indexOf($target[0]);
		if (targetIndex < 0) {
			return;
		}
		if (side === 'before') {
			$moving.insertBefore($target);
			targetRow.splice(targetIndex, 0, $moving);
		} else {
			$moving.insertAfter($target);
			targetRow.splice(targetIndex + 1, 0, $moving);
		}
		equalizeRow(sourceRemaining);
		equalizeRow(targetRow);
		$moving.data('ybpcxf-explicit-drop', true);
		selectItem($moving);
	}

	function updateDragModeFromEvent(event) {
		var count = activePaletteDrag ? activeDefinitionsFor(activePaletteDrag).length : 0;
		dragHorizontalMode = !!(event && event.shiftKey && count > 1 && count <= 4 && !paletteDragHasRowbreak(activePaletteDrag));
		$('body').toggleClass('ybpcxf-drag-horizontal', dragHorizontalMode);
		$('.ybpcxf-palette-helper-mode').text(dragHorizontalMode ? (YBPCXF_ADMIN.dropHorizontal || 'Place horizontally') : (YBPCXF_ADMIN.dropVertical || 'Place vertically'));
	}

	function refreshDropTargets() {
		initExistingFieldDraggables();
		refreshInsertionZones();
		refreshPreviewLabelAlignment();
		$fields.find('.ybpcxf-insert-zone').each(function () {
			var $zone = $(this);
			if ($zone.hasClass('ui-droppable')) {
				$zone.droppable('destroy');
			}
			$zone.droppable({
				accept: function (draggable) {
					var $draggable = $(draggable);
					if ($draggable.hasClass('ybpcxf-palette-item')) {
						return !$draggable.prop('disabled');
					}
					return isExistingFieldDrag($draggable);
				},
				hoverClass: 'is-drop-target',
				tolerance: 'pointer',
				over: function (event) { updateDragModeFromEvent(event); },
				drop: function (event, ui) {
					updateDragModeFromEvent(event);
					var $target = $(this);
					var $before = $target.nextAll('.ybpcxf-field-item').first();
					var $drag = $(ui.draggable);
					if (isExistingFieldDrag($drag)) {
						moveExistingToNewRow($drag, $before);
					} else {
						var count = paletteDragCount($drag);
						var horizontal = dragHorizontalMode && count > 1 && count <= 4;
						insertPaletteDefinitions($drag, $before, horizontal ? widthForColumns(count) : '100', horizontal);
					}
					refreshDropTargets();
				}
			});
		});

		$fields.find('.ybpcxf-side-drop').each(function () {
			var $zone = $(this);
			if ($zone.hasClass('ui-droppable')) {
				$zone.droppable('destroy');
			}
			$zone.droppable({
				accept: function (draggable) {
					var $draggable = $(draggable);
					var $target = $zone.closest('.ybpcxf-field-item');
					var row = rowForItem($target);
					if (isExistingFieldDrag($draggable)) {
						if (hiddenValue($draggable, '.ybpcxf-field-type') === 'rowbreak') {
							return false;
						}
						var extra = row.some(function ($item) { return $item[0] === $draggable[0]; }) ? 0 : 1;
						return row.length + extra <= 4;
					}
					if (!$draggable.hasClass('ybpcxf-palette-item') || $draggable.prop('disabled')) {
						return false;
					}
					var count = paletteDragCount($draggable);
					if (paletteDragHasRowbreak($draggable)) {
						return false;
					}
					if (count > 1 && !dragHorizontalMode) {
						return false;
					}
					return count >= 1 && count <= 4 && row.length + count <= 4;
				},
				hoverClass: 'is-drop-target',
				tolerance: 'pointer',
				over: function (event) { updateDragModeFromEvent(event); },
				drop: function (event, ui) {
					updateDragModeFromEvent(event);
					var $target = $(this).closest('.ybpcxf-field-item');
					var side = $(this).data('side');
					var row = rowForItem($target);
					var $drag = $(ui.draggable);
					if (isExistingFieldDrag($drag)) {
						moveExistingToSide($drag, $target, side);
						refreshDropTargets();
						return;
					}
					var count = paletteDragCount($drag);
					if (!count || count > 4 || paletteDragHasRowbreak($drag) || (count > 1 && !dragHorizontalMode) || row.length + count > 4) {
						return;
					}
					var $before = side === 'before' ? $target : $target.nextAll('.ybpcxf-field-item').first();
					var added = insertPaletteDefinitions($drag, $before, widthForColumns(row.length + count), true);
					if (added.length) {
						var merged = row.concat(added);
						equalizeRow(merged);
						selectItem(added[added.length - 1]);
					}
					refreshDropTargets();
				}
			});
		});
	}

	function addLibraryField(libraryId) {
		var library = YBPCXF_ADMIN.fieldLibrary || {};
		var definition = library[libraryId];
		if (!definition) {
			return;
		}
		if ($fields.find('.ybpcxf-field-library-id').filter(function () {
			return $(this).val() === libraryId;
		}).length) {
			return;
		}
		definition = $.extend({}, definition, {library_id: libraryId});
		addDefinition(definition);
	}

	function addTypeField(type) {
		var config = getTypeConfig(type);
		var definition = {
			type: type,
			key: config.input ? nextFieldKey() : '',
			label: config.input ? (config.label || '') : '',
			label_position: 'top',
			width: '100',
			required: 0
		};
		addDefinition(definition);
	}

	function ensureStandardEmail() {
		if ($fields.find('.ybpcxf-field-standard').filter(function () { return $(this).val() === 'email'; }).length) {
			return;
		}
		var definition = $.extend({}, YBPCXF_ADMIN.standardEmail || {});
		if (definition && definition.type) {
			addDefinition(definition);
		}
	}

	function rebuildEmailFieldSelects() {
		var options = [];
		$fields.find('.ybpcxf-field-item').each(function () {
			var $item = $(this);
			if (hiddenValue($item, '.ybpcxf-field-type') !== 'email') {
				return;
			}
			var key = hiddenValue($item, '.ybpcxf-field-key');
			var label = hiddenValue($item, '.ybpcxf-field-label') || key;
			if (key) {
				options.push({key: key, label: label});
			}
		});
		$('.ybpcxf-email-field-select').each(function () {
			var $select = $(this);
			var selected = $select.val();
			var emptyLabel = $select.data('empty-label') || '';
			$select.empty().append($('<option>', {value: '', text: emptyLabel}));
			options.forEach(function (option) {
				$select.append($('<option>', {value: option.key, text: option.label}));
			});
			$select.val(selected);
		});
	}

	function readableTag(label, key) {
		label = String(label || key || '').replace(/[{}|]/g, '');
		return '{' + label + '|' + key + '}';
	}

	function rebuildMailTags() {
		var $wrap = $('.ybpcxf-dynamic-field-tags');
		if (!$wrap.length) {
			return;
		}
		$wrap.empty();
		$fields.find('.ybpcxf-field-item').each(function () {
			var $item = $(this);
			var type = hiddenValue($item, '.ybpcxf-field-type');
			var key = hiddenValue($item, '.ybpcxf-field-key');
			var label = hiddenValue($item, '.ybpcxf-field-label') || key;
			if (!isInputType(type) || !key) {
				return;
			}
			$('<button>', {
				type: 'button',
				'class': 'button ybpcxf-insert-tag',
				'data-tag': readableTag(label, key),
				title: '{' + key + '}',
				text: label
			}).appendTo($wrap);
		});
	}

	function rebuildPaletteAvailability() {
		var used = {};
		$fields.find('.ybpcxf-field-library-id').each(function () {
			var id = $(this).val();
			if (id) {
				used[id] = true;
			}
		});
		$('.ybpcxf-palette-item[data-kind="library"]').each(function () {
			var id = $(this).data('library-id');
			var isUsed = !!used[id];
			$(this).toggleClass('is-used', isUsed).prop('disabled', isUsed);
			if (isUsed) {
				$(this).removeClass('is-palette-selected').attr('aria-pressed', 'false');
			}
		});
	}

	function rebuildAllDynamicUI() {
		rebuildMailTags();
		rebuildEmailFieldSelects();
		rebuildPaletteAvailability();
	}

	function editorSetValue(editorId, value) {
		var $textarea = $('#' + editorId);
		$textarea.val(value || '');
		if (window.tinymce) {
			var editor = window.tinymce.get(editorId);
			if (editor) {
				editor.setContent(value || '');
			}
		}
	}

	function applySettings(settings) {
		settings = settings || {};
		Object.keys(settings).forEach(function (key) {
			var selector = '[name="ybpcxf_settings[' + key + ']"]';
			var $control = $(selector);
			if (!$control.length) {
				return;
			}
			if ($control.first().is(':checkbox')) {
				$control.prop('checked', !!settings[key]);
			} else {
				$control.val(settings[key]);
			}
		});
		if (Object.prototype.hasOwnProperty.call(settings, 'confirm_html')) {
			editorSetValue('ybpcxf_confirm_html_editor', settings.confirm_html);
		}
		if (Object.prototype.hasOwnProperty.call(settings, 'thanks_html')) {
			editorSetValue('ybpcxf_thanks_html_editor', settings.thanks_html);
		}
	}

	function applyTemplate(templateId) {
		var templates = YBPCXF_ADMIN.formTemplates || {};
		var template = templates[templateId];
		if (!template) {
			return;
		}
		if (!window.confirm(YBPCXF_ADMIN.applyTemplate)) {
			return;
		}
		selectItem(null);
		$fields.empty();
		(template.fields || []).forEach(function (field) {
			addDefinition($.extend({}, field));
		});
		ensureStandardEmail();
		applySettings(template.settings || {});
		if (Object.prototype.hasOwnProperty.call(template, 'page_content')) {
			editorSetValue('ybpcxf_page_content_editor', template.page_content);
		}
		$('#ybpcxf-template-slug').val(template.slug || '');
		rebuildAllDynamicUI();
		var $first = $fields.find('.ybpcxf-field-item').first();
		if ($first.length) {
			selectItem($first);
		}
	}

	function initExistingFieldDraggables() {
		if (!$fields.length) {
			return;
		}
		$fields.children('.ybpcxf-field-item').each(function () {
			var $item = $(this);
			if ($item.hasClass('ui-draggable')) {
				return;
			}
			$item.draggable({
				handle: '.ybpcxf-handle',
				cursor: 'grabbing',
				helper: function () {
					var $helper = $item.clone().removeAttr('id').addClass('ybpcxf-existing-helper');
					$helper.find('.ybpcxf-side-drop').remove();
					return $helper;
				},
				appendTo: 'body',
				zIndex: 100000,
				revert: 'invalid',
				distance: 5,
				start: function (event) {
					sortableStartRow = rowForItem($item).map(function ($rowItem) { return $rowItem[0]; });
					$item.removeData('ybpcxf-explicit-drop');
					activePaletteDrag = null;
					dragHorizontalMode = false;
					$('body').addClass('ybpcxf-is-dragging-field ybpcxf-is-dragging-existing');
					refreshDropTargets();
				},
				stop: function () {
					$item.removeData('ybpcxf-explicit-drop');
					sortableStartRow = [];
					dragHorizontalMode = false;
					$('body').removeClass('ybpcxf-is-dragging-field ybpcxf-is-dragging-existing ybpcxf-drag-horizontal');
					refreshDropTargets();
				}
			});
		});
	}

	function initDragDrop() {
		if (!$fields.length) {
			return;
		}

		initExistingFieldDraggables();

		$('.ybpcxf-palette-item').attr('aria-pressed', 'false').each(function () {
			var $item = $(this);
			var description = $item.attr('data-description') || YBPCXF_ADMIN.paletteHint || '';
			$item.attr('title', description);
		}).draggable({
			cancel: false,
			cursor: 'grab',
			helper: function () {
				var $source = $(this);
				preparePaletteDragSelection($source);
				var count = paletteDragSources($source).length;
				var $helper = $source.clone().removeAttr('id').removeClass('is-palette-selected').addClass('ybpcxf-palette-helper').css('width', Math.max(180, $source.outerWidth()));
				if (count > 1) {
					$('<span>', {'class': 'ybpcxf-palette-helper-count', text: '×' + count}).appendTo($helper);
					$('<span>', {'class': 'ybpcxf-palette-helper-mode', text: (YBPCXF_ADMIN.dropVertical || 'Place vertically')}).appendTo($helper);
				}
				return $helper;
			},
			appendTo: 'body',
			zIndex: 100000,
			revert: 'invalid',
			distance: 5,
			start: function (event) {
				activePaletteDrag = $(this);
				activePaletteDefinitions = paletteDefinitionsForDrag(activePaletteDrag).map(function (definition) { return $.extend({}, definition); });
				var count = activePaletteDefinitions.length;
				suppressPaletteClick = true;
				pendingPaletteSingleSelect = null;
				updateDragModeFromEvent(event);
				$('body').addClass('ybpcxf-is-dragging-field').toggleClass('ybpcxf-is-dragging-multiple', count > 1);
				refreshDropTargets();
			},
			drag: function (event) {
				updateDragModeFromEvent(event);
			},
			stop: function () {
				activePaletteDrag = null;
				activePaletteDefinitions = [];
				dragHorizontalMode = false;
				$('body').removeClass('ybpcxf-is-dragging-field ybpcxf-is-dragging-multiple ybpcxf-drag-horizontal');
				window.setTimeout(function () {
					suppressPaletteClick = false;
				}, 0);
			}
		});

		$(document).off('.ybpcxfDrag').on('keydown.ybpcxfDrag keyup.ybpcxfDrag', function (event) {
			if (!activePaletteDrag) {
				return;
			}
			updateDragModeFromEvent(event);
		});

		refreshDropTargets();
	}

	$('.ybpcxf-editor-tabs').on('click', '.ybpcxf-tab', function () {
		var tab = $(this).data('ybpcxf-tab');
		$('.ybpcxf-tab').removeClass('is-active').attr('aria-selected', 'false');
		$(this).addClass('is-active').attr('aria-selected', 'true');
		$('.ybpcxf-tab-panel').removeClass('is-active').prop('hidden', true);
		$('.ybpcxf-tab-panel[data-ybpcxf-panel="' + tab + '"]').addClass('is-active').prop('hidden', false);
		if (window.tinymce) {
			window.setTimeout(function () {
				$(window).trigger('resize');
			}, 0);
		}
		try {
			window.sessionStorage.setItem('ybpcxfActiveTab', tab);
		} catch (e) {
			// Storage is optional.
		}
	});

	if ($fields.length) {
		$fields.on('click', '.ybpcxf-field-item', function (event) {
			if ($(event.target).closest('.ybpcxf-handle').length) {
				return;
			}
			selectItem($(this));
		});

		$('.ybpcxf-palette-item').on('mousedown', function (event) {
			if (event.which !== 1 || $(this).prop('disabled')) {
				return;
			}
			var $item = $(this);
			var hasModifier = !!(event.shiftKey || event.ctrlKey || event.metaKey);
			if (!hasModifier && $item.hasClass('is-palette-selected') && selectedPaletteItems().length > 1) {
				// Finder/Explorer behaviour: keep the group selected while a drag may start.
				pendingPaletteSingleSelect = $item;
				return;
			}
			pendingPaletteSingleSelect = null;
			selectPaletteItem($item, event);
		}).on('click', function (event) {
			if (suppressPaletteClick) {
				event.preventDefault();
				pendingPaletteSingleSelect = null;
				return;
			}
			if (pendingPaletteSingleSelect && pendingPaletteSingleSelect[0] === this) {
				clearPaletteSelection();
				$(this).addClass('is-palette-selected').attr('aria-pressed', 'true');
				paletteAnchor = paletteItems().toArray().indexOf(this);
			}
			pendingPaletteSingleSelect = null;
		}).on('dblclick', function (event) {
			event.preventDefault();
			var $button = $(this);
			if ($button.prop('disabled')) {
				return;
			}
			clearPaletteSelection();
			$button.addClass('is-palette-selected').attr('aria-pressed', 'true');
			if ($button.data('kind') === 'library') {
				addLibraryField($button.data('library-id'));
			} else if ($button.data('kind') === 'type') {
				addTypeField($button.data('field-type'));
			}
			clearPaletteSelection();
			paletteAnchor = null;
		});

		$('#ybpcxf-add-field').on('click', function () {
			addTypeField($('#ybpcxf-new-field-type').val());
		});

		$('#ybpcxf-palette-search').on('input', function () {
			var needle = ($(this).val() || '').toLowerCase();
			$('.ybpcxf-palette-item').each(function () {
				var text = ($(this).text() || '').toLowerCase();
				$(this).toggle(!needle || text.indexOf(needle) !== -1);
			});
		});

		$('#ybpcxf-prop-type').on('change', function () {
			var type = $(this).val();
			setSelectedProperty('.ybpcxf-field-type', type);
			if ($selected.length) {
				if (isInputType(type) && !hiddenValue($selected, '.ybpcxf-field-key')) {
					hiddenValue($selected, '.ybpcxf-field-key', nextFieldKey());
				}
				if (!isInputType(type)) {
					hiddenValue($selected, '.ybpcxf-field-key', '');
				}
			}
			refreshPropertyVisibility();
			rebuildAllDynamicUI();
		});
		$('#ybpcxf-prop-label').on('input', function () {
			setSelectedProperty('.ybpcxf-field-label', $(this).val());
			rebuildEmailFieldSelects();
			rebuildMailTags();
		});
		$('#ybpcxf-prop-label-position').on('change', function () {
			setSelectedProperty('.ybpcxf-field-label-position', $(this).val());
		});
		$('#ybpcxf-prop-width').on('change', function () {
			setSelectedProperty('.ybpcxf-field-width', $(this).val());
		});
		$('#ybpcxf-prop-required').on('change', function () {
			setSelectedProperty('.ybpcxf-field-required', $(this).is(':checked') ? '1' : '0');
		});
		$('#ybpcxf-prop-placeholder').on('input', function () {
			setSelectedProperty('.ybpcxf-field-placeholder', $(this).val());
		});
		$('#ybpcxf-prop-description').on('input', function () {
			setSelectedProperty('.ybpcxf-field-description', $(this).val());
		});
		$('#ybpcxf-prop-choices').on('input', function () {
			if ($selected.length) {
				$selected.find('.ybpcxf-field-choices').val($(this).val());
			}
		});
		$('#ybpcxf-prop-content').on('input', function () {
			if ($selected.length) {
				$selected.find('.ybpcxf-field-content').val($(this).val());
				updatePreview($selected);
			}
		});
		$('#ybpcxf-prop-remove').on('click', function () {
			if (!$selected.length || $selected.attr('data-removable') !== '1') {
				return;
			}
			if (window.confirm(YBPCXF_ADMIN.confirm)) {
				var $removed = $selected;
				var row = rowForItem($removed);
				$removed.remove();
				row = row.filter(function ($item) {
					return $item[0] !== $removed[0] && $.contains($fields[0], $item[0]);
				});
				equalizeRow(row);
				selectItem(null);
				rebuildAllDynamicUI();
				refreshDropTargets();
			}
		});
	}


	$('#ybpcxf-apply-template').on('click', function () {
		applyTemplate($('#ybpcxf-template-select').val());
	});

	$(document).on('focus', '.ybpcxf-mail-template', function () {
		lastMailTarget = this;
	});

	$(document).on('click', '.ybpcxf-insert-tag', function () {
		var tag = $(this).data('tag');
		if (!lastMailTarget) {
			lastMailTarget = document.querySelector('.ybpcxf-mail-template');
		}
		if (!lastMailTarget) {
			return;
		}
		var el = lastMailTarget;
		var start = typeof el.selectionStart === 'number' ? el.selectionStart : el.value.length;
		var end = typeof el.selectionEnd === 'number' ? el.selectionEnd : el.value.length;
		el.value = el.value.substring(0, start) + tag + el.value.substring(end);
		el.focus();
		el.selectionStart = el.selectionEnd = start + tag.length;
	});


	$(document).on('click', '.ybpcxf-insert-editor-tag', function () {
		var tag = $(this).data('tag') || '';
		var editorId = $(this).data('editor') || '';
		if (!tag || !editorId) {
			return;
		}
		if (window.tinymce) {
			var editor = window.tinymce.get(editorId);
			if (editor && !editor.isHidden()) {
				editor.focus();
				editor.execCommand('mceInsertContent', false, tag);
				return;
			}
		}
		var el = document.getElementById(editorId);
		if (!el) {
			return;
		}
		var start = typeof el.selectionStart === 'number' ? el.selectionStart : el.value.length;
		var end = typeof el.selectionEnd === 'number' ? el.selectionEnd : el.value.length;
		el.value = el.value.substring(0, start) + tag + el.value.substring(end);
		el.focus();
		el.selectionStart = el.selectionEnd = start + tag.length;
	});


	$(document).on('click', '.ybpcxf-delete-button', function (event) {
		var message = $(this).data('confirm') || '';
		if (message && !window.confirm(message)) {
			event.preventDefault();
		}
	});

	$fields.find('.ybpcxf-field-item').each(function () {
		updatePreview($(this));
	});
	initDragDrop();
	rebuildAllDynamicUI();

	try {
		var storedTab = window.sessionStorage.getItem('ybpcxfActiveTab');
		if (storedTab && $('.ybpcxf-tab[data-ybpcxf-tab="' + storedTab + '"]').length) {
			$('.ybpcxf-tab[data-ybpcxf-tab="' + storedTab + '"]').trigger('click');
		}
	} catch (e) {
		// Storage is optional.
	}
})(jQuery);
