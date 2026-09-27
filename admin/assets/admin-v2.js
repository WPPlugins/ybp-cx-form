/* Human-readable source shipped directly; no minification or build step is required. */
(function ($) {
    'use strict';
    var config = window.YBPCXF_ADMIN || {};
    var $canvas = $('#ybpcxf-fields');
    var $properties = $('#ybpcxf-properties-form');
    var $propertiesEmpty = $('#ybpcxf-properties-empty');
    var selectedNodes = [];
    var activeNode = null;
    var copyBuffer = [];
    var history = [];
    var historyIndex = -1;
    var restoringHistory = false;
    var propertyCommitTimer = null;
    var lastMailTarget = null;
    var dragStartState = null;
    var marquee = null;
    var marqueeOrigin = null;
    var selectionAnchorNode = null;
    var paletteAnchor = null;
    var activePaletteDrag = null;
    var activePaletteDefinitions = [];
    var suppressPaletteClick = false;
    var pendingPaletteSingleSelect = null;
    var paletteDragHorizontal = false;
    function nextIndex() {
        return 'n' + Date.now() + Math.floor(Math.random() * 100000);
    }
    function nextFieldKey() {
        return 'field_' + Date.now() + Math.floor(Math.random() * 100000);
    }
    function nextGroupId(prefix) {
        return (prefix || 'group') + '_' + Date.now() + '_' + Math.floor(Math.random() * 100000);
    }
    function fieldTypes() {
        return config.fieldTypes || {};
    }
    function getTypeConfig(type) {
        return fieldTypes()[type] || {};
    }
    function designerDefaults(type) {
        var d = getTypeConfig(type).designer || {};
        return {
            w: Math.max(1, parseInt(d.w, 10) || 18),
            h: Math.max(1, parseInt(d.h, 10) || 4),
            minW: Math.max(1, parseInt(d.min_w, 10) || 8),
            minH: Math.max(1, parseInt(d.min_h, 10) || 3),
            labelW: Math.max(0, parseInt(d.label_w, 10) || 8),
            labelH: Math.max(0, parseInt(d.label_h, 10) || 2)
        };
    }
    function isInputType(type) {
        return !!getTypeConfig(type).input;
    }
    function hiddenValue($item, selector, value) {
        var $input = $item.find(selector).first();
        if (arguments.length === 3) {
            $input.val(value);
        }
        return $input.val() || '';
    }
    function intValue($item, selector, fallback) {
        var value = parseInt(hiddenValue($item, selector), 10);
        return isFinite(value) ? value : fallback;
    }
    function canvasWidthUnits() {
        return Math.max(24, parseInt($('#ybpcxf-layout-width').val(), 10) || parseInt($canvas.attr('data-layout-width'), 10) || 48);
    }
    function canvasHeightUnits() {
        return Math.max(8, parseInt($('#ybpcxf-layout-height').val(), 10) || parseInt($canvas.attr('data-layout-height'), 10) || 40);
    }
    function recommendedWidthUnits() {
        return Math.max(24, parseInt($('#ybpcxf-layout-recommended-width').val(), 10) || parseInt($canvas.attr('data-recommended-width'), 10) || 48);
    }
    function metrics() {
        if (!$canvas.length) {
            return { x: 16, y: 12 };
        }
        var style = window.getComputedStyle($canvas[0]);
        var fontSize = parseFloat(style.fontSize) || 16;
        var lineHeight = parseFloat(style.lineHeight);
        if (!isFinite(lineHeight)) {
            lineHeight = fontSize * 1.5;
        }
        return { x: fontSize, y: lineHeight / 2 };
    }
    function snap(value, unit) {
        return Math.max(0, Math.round(value / unit));
    }
    function nodeKind($node) {
        return $node.attr('data-node') === 'label' ? 'label' : 'control';
    }
    function nodeField($node) {
        return $node.closest('.ybpcxf-field-item');
    }
    function geometrySelectors(kind) {
        if (kind === 'label') {
            return { x: '.ybpcxf-label-x', y: '.ybpcxf-label-y', w: '.ybpcxf-label-w', h: '.ybpcxf-label-h' };
        }
        return { x: '.ybpcxf-layout-x', y: '.ybpcxf-layout-y', w: '.ybpcxf-layout-w', h: '.ybpcxf-layout-h' };
    }
    function nodeGeometry($node) {
        var $item = nodeField($node);
        var sel = geometrySelectors(nodeKind($node));
        return {
            x: intValue($item, sel.x, 0),
            y: intValue($item, sel.y, 0),
            w: Math.max(1, intValue($item, sel.w, 1)),
            h: Math.max(1, intValue($item, sel.h, 1))
        };
    }
    function setNodeGeometry($node, geom, skipStyle) {
        var $item = nodeField($node);
        var sel = geometrySelectors(nodeKind($node));
        hiddenValue($item, sel.x, Math.max(0, Math.round(geom.x)));
        hiddenValue($item, sel.y, Math.max(0, Math.round(geom.y)));
        hiddenValue($item, sel.w, Math.max(1, Math.round(geom.w)));
        hiddenValue($item, sel.h, Math.max(1, Math.round(geom.h)));
        if (!skipStyle) {
            applyNodeGeometry($node);
        }
    }
    function minGeometry($node) {
        var $item = nodeField($node);
        if (nodeKind($node) === 'label') {
            return { w: 1, h: 1 };
        }
        return {
            w: Math.max(1, intValue($item, '.ybpcxf-min-w', 1)),
            h: Math.max(1, intValue($item, '.ybpcxf-min-h', 1))
        };
    }
    function applyNodeGeometry($node) {
        if (!$node || !$node.length || !$canvas.length) {
            return;
        }
        var m = metrics();
        var g = nodeGeometry($node);
        $node.css({
            left: (g.x * m.x) + 'px',
            top: (g.y * m.y) + 'px',
            width: (g.w * m.x) + 'px',
            height: (g.h * m.y) + 'px'
        });
    }
    function updateCanvasSize() {
        if (!$canvas.length) {
            return;
        }
        var m = metrics();
        var width = canvasWidthUnits();
        var height = canvasHeightUnits();
        var recommended = recommendedWidthUnits();
        $canvas.css({
            width: (width * m.x) + 'px',
            height: (height * m.y) + 'px',
            '--ybpcxf-grid-x': m.x + 'px',
            '--ybpcxf-grid-y': m.y + 'px'
        });
        $canvas.attr('data-layout-width', width).attr('data-layout-height', height);
        $canvas.find('.ybpcxf-max-width-line').css('left', (recommended * m.x) + 'px');
        $('#ybpcxf-layout-width-display').text(width);
        $('#ybpcxf-layout-height-display').text(height);
        $('#ybpcxf-layout-warning').prop('hidden', width <= recommended);
        $canvas.find('.ybpcxf-design-node').each(function () { applyNodeGeometry($(this)); });
    }
    function rectOverlap(a, b) {
        return a.x < b.x + b.w && a.x + a.w > b.x && a.y < b.y + b.h && a.y + a.h > b.y;
    }
    function visibleNodes(exclude) {
        return $canvas.find('.ybpcxf-design-node').filter(function () {
            var $node = $(this);
            if ($node.hasClass('is-hidden-label')) {
                return false;
            }
            if (exclude && exclude.indexOf(this) !== -1) {
                return false;
            }
            return true;
        });
    }
    function hasCollision(nodes) {
        nodes = nodes || [];
        var movingRects = nodes.filter(function ($node) { return !$node.hasClass('is-hidden-label'); }).map(function ($node) {
            return { node: $node[0], rect: nodeGeometry($node) };
        });
        for (var i = 0; i < movingRects.length; i++) {
            for (var j = i + 1; j < movingRects.length; j++) {
                if (rectOverlap(movingRects[i].rect, movingRects[j].rect)) {
                    return true;
                }
            }
        }
        var excluded = movingRects.map(function (r) { return r.node; });
        var collision = false;
        visibleNodes(excluded).each(function () {
            var other = nodeGeometry($(this));
            movingRects.some(function (moving) {
                if (rectOverlap(moving.rect, other)) {
                    collision = true;
                    return true;
                }
                return false;
            });
            return !collision;
        });
        return collision;
    }
    function withinCanvas($node) {
        var g = nodeGeometry($node);
        return g.x >= 0 && g.y >= 0 && g.x + g.w <= canvasWidthUnits() && g.y + g.h <= canvasHeightUnits();
    }
    function selectionContains($node) {
        return selectedNodes.some(function (el) { return el === $node[0]; });
    }
    function clearSelection() {
        selectedNodes = [];
        activeNode = null;
        selectionAnchorNode = null;
        $canvas.find('.ybpcxf-design-node').removeClass('is-selected is-active-node');
        updateSelectionStatus();
        showProperties(null);
    }
    function setSelection(nodes, active) {
        selectedNodes = [];
        (nodes || []).forEach(function (node) {
            var el = node && node.jquery ? node[0] : node;
            if (el && selectedNodes.indexOf(el) === -1) {
                selectedNodes.push(el);
            }
        });
        var requestedActive = active ? (active.jquery ? active[0] : active) : null;
        activeNode = requestedActive && selectedNodes.indexOf(requestedActive) !== -1
            ? requestedActive
            : (selectedNodes.length ? selectedNodes[selectedNodes.length - 1] : null);
        $canvas.find('.ybpcxf-design-node').removeClass('is-selected is-active-node');
        selectedNodes.forEach(function (el) { $(el).addClass('is-selected'); });
        if (activeNode) {
            $(activeNode).addClass('is-active-node');
        }
        updateSelectionStatus();
        showProperties(activeNode ? $(activeNode) : null);
    }
    function toggleSelection($node) {
        var nodes = selectedNodes.slice();
        var pos = nodes.indexOf($node[0]);
        if (pos === -1) {
            nodes.push($node[0]);
            setSelection(nodes, $node);
        }
        else {
            nodes.splice(pos, 1);
            setSelection(nodes, nodes.length ? $(nodes[nodes.length - 1]) : null);
        }
    }
    function orderedDesignNodes() {
        return $canvas.find('.ybpcxf-design-node:visible').toArray().sort(function (a, b) {
            var ga = nodeGeometry($(a));
            var gb = nodeGeometry($(b));
            if (ga.y !== gb.y) {
                return ga.y - gb.y;
            }
            if (ga.x !== gb.x) {
                return ga.x - gb.x;
            }
            return $(a).index() - $(b).index();
        });
    }
    function selectNodeWithModifier($node, event) {
        if (event && (event.ctrlKey || event.metaKey)) {
            toggleSelection($node);
            selectionAnchorNode = $node[0];
            return true;
        }
        if (event && event.shiftKey) {
            var ordered = orderedDesignNodes();
            var anchor = selectionAnchorNode && ordered.indexOf(selectionAnchorNode) !== -1 ? selectionAnchorNode : (activeNode && ordered.indexOf(activeNode) !== -1 ? activeNode : null);
            if (!anchor) {
                setSelection([$node[0]], $node);
                selectionAnchorNode = $node[0];
                return true;
            }
            var from = ordered.indexOf(anchor);
            var to = ordered.indexOf($node[0]);
            if (from !== -1 && to !== -1) {
                var range = ordered.slice(Math.min(from, to), Math.max(from, to) + 1);
                setSelection(range, $node);
            }
            return true;
        }
        return false;
    }
    function updateSelectionStatus() {
        var count = selectedNodes.length;
        var template = (config.designer && config.designer.selectedCount) ? String(config.designer.selectedCount) : '%d selected';
        $('#ybpcxf-selection-status').text(count > 1 ? template.replace('%d', count) : '');
    }
    function controlPreviewText(type, $item) {
        var label = hiddenValue($item, '.ybpcxf-field-label');
        var content = $item.find('.ybpcxf-field-content').val() || '';
        if (type === 'heading') {
            return label || getTypeConfig(type).label || 'Heading';
        }
        if (type === 'label') {
            return label || getTypeConfig(type).label || 'Label';
        }
        if (type === 'paragraph') {
            return content.replace(/<[^>]*>/g, '').trim() || getTypeConfig(type).label || 'Text block';
        }
        if (type === 'divider') {
            return '────────────';
        }
        if (type === 'spacer') {
            return getTypeConfig(type).label || 'Spacer';
        }
        if (type === 'radio' || type === 'checkboxes') {
            return '○ Choice   ○ Choice';
        }
        if (type === 'select') {
            return '▼ Select';
        }
        if (type === 'textarea') {
            return getTypeConfig(type).label || 'Textarea';
        }
        if (type === 'acceptance') {
            return '□';
        }
        var placeholder = hiddenValue($item, '.ybpcxf-field-placeholder');
        return placeholder || '────────────';
    }
    function ensureNodeStructure($item) {
        var type = hiddenValue($item, '.ybpcxf-field-type') || 'text';
        var input = isInputType(type);
        var $label = $item.children('.ybpcxf-design-label-node');
        if (input && !$label.length) {
            $label = $('<div class="ybpcxf-design-node ybpcxf-design-label-node" data-node="label"><span class="ybpcxf-design-label-text"></span><span class="ybpcxf-preview-required"></span></div>');
            $item.append($label);
        }
        if (!input && $label.length) {
            $label.remove();
        }
        var $control = $item.children('.ybpcxf-design-control-node');
        if (!$control.length) {
            $control = $('<div class="ybpcxf-design-node ybpcxf-design-control-node" data-node="control"><span class="ybpcxf-design-control-text"></span></div>');
            $item.append($control);
        }
        $control.attr('data-preview-type', type);
    }
    function updatePreview($item) {
        if (!$item || !$item.length) {
            return;
        }
        ensureNodeStructure($item);
        var type = hiddenValue($item, '.ybpcxf-field-type') || 'text';
        var label = hiddenValue($item, '.ybpcxf-field-label') || getTypeConfig(type).label || type;
        var required = hiddenValue($item, '.ybpcxf-field-required') === '1';
        var showLabel = hiddenValue($item, '.ybpcxf-field-label-position') !== 'hidden';
        $item.children('.ybpcxf-design-label-node').toggleClass('is-hidden-label', !showLabel).find('.ybpcxf-design-label-text').text(label);
        $item.children('.ybpcxf-design-label-node').find('.ybpcxf-preview-required').text(required ? ' *' : '');
        $item.children('.ybpcxf-design-control-node').attr('data-preview-type', type).find('.ybpcxf-design-control-text').text(controlPreviewText(type, $item));
        applyNodeGeometry($item.children('.ybpcxf-design-node'));
    }
    function refreshPropertyVisibility() {
        if (!activeNode) {
            return;
        }
        var $node = $(activeNode);
        var $item = nodeField($node);
        var type = hiddenValue($item, '.ybpcxf-field-type') || 'text';
        var cfg = getTypeConfig(type);
        var input = !!cfg.input;
        var locked = $item.attr('data-type-locked') === '1';
        $('#ybpcxf-prop-type').prop('disabled', locked);
        $('.ybpcxf-prop-label-wrap').toggle(type !== 'divider' && type !== 'spacer');
        $('.ybpcxf-prop-label-visible-wrap').toggle(input);
        $('.ybpcxf-prop-required-wrap').toggle(input);
        $('.ybpcxf-prop-placeholder-wrap').toggle(['text', 'email', 'tel', 'url', 'number', 'date', 'textarea'].indexOf(type) !== -1);
        $('.ybpcxf-prop-description-wrap').toggle(input);
        $('.ybpcxf-prop-choices-wrap').toggle(!!cfg.choices);
        $('.ybpcxf-prop-content-wrap').toggle(!!cfg.content);
        $('.ybpcxf-prop-tab-order-wrap').toggle(input && nodeKind($node) === 'control');
        $('#ybpcxf-prop-remove').toggle($item.attr('data-removable') === '1');
    }
    function showProperties($node) {
        if (!$node || !$node.length) {
            $properties.prop('hidden', true);
            $propertiesEmpty.prop('hidden', false);
            return;
        }
        var $item = nodeField($node);
        $propertiesEmpty.prop('hidden', true);
        $properties.prop('hidden', false);
        $('#ybpcxf-prop-type').val(hiddenValue($item, '.ybpcxf-field-type'));
        $('#ybpcxf-prop-label').val(hiddenValue($item, '.ybpcxf-field-label'));
        $('#ybpcxf-prop-label-visible').prop('checked', hiddenValue($item, '.ybpcxf-field-label-position') !== 'hidden');
        $('#ybpcxf-prop-required').prop('checked', hiddenValue($item, '.ybpcxf-field-required') === '1');
        $('#ybpcxf-prop-placeholder').val(hiddenValue($item, '.ybpcxf-field-placeholder'));
        $('#ybpcxf-prop-description').val(hiddenValue($item, '.ybpcxf-field-description'));
        $('#ybpcxf-prop-choices').val($item.find('.ybpcxf-field-choices').val() || '');
        $('#ybpcxf-prop-content').val($item.find('.ybpcxf-field-content').val() || '');
        var g = nodeGeometry($node);
        $('#ybpcxf-prop-x').val(g.x);
        $('#ybpcxf-prop-y').val(g.y);
        $('#ybpcxf-prop-w').val(g.w);
        $('#ybpcxf-prop-h').val(g.h);
        $('#ybpcxf-prop-tab-order').val(hiddenValue($item, '.ybpcxf-tab-order'));
        refreshPropertyVisibility();
    }
    function updateGeometryProperties() {
        if (activeNode) {
            showProperties($(activeNode));
        }
    }
    function captureState() {
        var fields = [];
        $canvas.children('.ybpcxf-field-item').each(function () {
            fields.push(this.outerHTML);
        });
        return JSON.stringify({
            width: canvasWidthUnits(),
            height: canvasHeightUnits(),
            fields: fields
        });
    }
    function commitHistory() {
        if (restoringHistory || !$canvas.length) {
            return;
        }
        var state = captureState();
        if (historyIndex >= 0 && history[historyIndex] === state) {
            return;
        }
        history = history.slice(0, historyIndex + 1);
        history.push(state);
        if (history.length > 80) {
            history.shift();
        }
        historyIndex = history.length - 1;
    }
    function scheduleHistoryCommit() {
        window.clearTimeout(propertyCommitTimer);
        propertyCommitTimer = window.setTimeout(commitHistory, 350);
    }
    function restoreState(state) {
        if (!state) {
            return;
        }
        var data;
        try {
            data = JSON.parse(state);
        }
        catch (e) {
            return;
        }
        restoringHistory = true;
        clearSelection();
        $canvas.children('.ybpcxf-field-item').remove();
        (data.fields || []).forEach(function (html) {
            $canvas.append($(html));
        });
        $('#ybpcxf-layout-width').val(data.width || 48);
        $('#ybpcxf-layout-height').val(data.height || 40);
        refreshDesigner();
        restoringHistory = false;
    }
    function undo() {
        if (historyIndex <= 0) {
            return;
        }
        historyIndex--;
        restoreState(history[historyIndex]);
    }
    function redo() {
        if (historyIndex >= history.length - 1) {
            return;
        }
        historyIndex++;
        restoreState(history[historyIndex]);
    }
    function recalcAutoTabOrder() {
        var manual = {};
        var autos = [];
        $canvas.children('.ybpcxf-field-item').each(function () {
            var $item = $(this);
            var type = hiddenValue($item, '.ybpcxf-field-type');
            if (!isInputType(type)) {
                return;
            }
            var order = intValue($item, '.ybpcxf-tab-order', 0);
            if (hiddenValue($item, '.ybpcxf-tab-manual') === '1' && order > 0) {
                manual[order] = true;
            }
            else {
                autos.push($item);
            }
        });
        autos.sort(function (a, b) {
            var ay = intValue(a, '.ybpcxf-layout-y', 0), by = intValue(b, '.ybpcxf-layout-y', 0);
            if (ay !== by) {
                return ay - by;
            }
            return intValue(a, '.ybpcxf-layout-x', 0) - intValue(b, '.ybpcxf-layout-x', 0);
        });
        var order = 1;
        autos.forEach(function ($item) {
            while (manual[order]) {
                order++;
            }
            hiddenValue($item, '.ybpcxf-tab-order', order);
            order++;
        });
    }
    function firstFreePosition(w, h, startY) {
        var maxW = canvasWidthUnits();
        var maxH = canvasHeightUnits();
        for (var y = Math.max(0, startY || 0); y + h <= maxH; y++) {
            for (var x = 0; x + w <= maxW; x++) {
                var rect = { x: x, y: y, w: w, h: h };
                var hit = false;
                visibleNodes().each(function () {
                    if (rectOverlap(rect, nodeGeometry($(this)))) {
                        hit = true;
                        return false;
                    }
                });
                if (!hit) {
                    return { x: x, y: y };
                }
            }
        }
        return null;
    }
    function initializeMissingLayouts() {
        var cursorY = 0;
        $canvas.children('.ybpcxf-field-item').each(function () {
            var $item = $(this);
            if ($item.attr('data-layout-ready') === '1' && hiddenValue($item, '.ybpcxf-layout-x') !== '' && hiddenValue($item, '.ybpcxf-layout-y') !== '') {
                updatePreview($item);
                cursorY = Math.max(cursorY, intValue($item, '.ybpcxf-layout-y', 0) + intValue($item, '.ybpcxf-layout-h', 4) + 2);
                return;
            }
            var type = hiddenValue($item, '.ybpcxf-field-type') || 'text';
            var d = designerDefaults(type);
            hiddenValue($item, '.ybpcxf-layout-x', 0);
            hiddenValue($item, '.ybpcxf-layout-y', cursorY + (isInputType(type) && hiddenValue($item, '.ybpcxf-field-label-position') !== 'hidden' ? d.labelH : 0));
            hiddenValue($item, '.ybpcxf-layout-w', d.w);
            hiddenValue($item, '.ybpcxf-layout-h', d.h);
            hiddenValue($item, '.ybpcxf-min-w', d.minW);
            hiddenValue($item, '.ybpcxf-min-h', d.minH);
            hiddenValue($item, '.ybpcxf-label-x', 0);
            hiddenValue($item, '.ybpcxf-label-y', cursorY);
            hiddenValue($item, '.ybpcxf-label-w', isInputType(type) && hiddenValue($item, '.ybpcxf-field-label-position') !== 'hidden' ? d.w : 0);
            hiddenValue($item, '.ybpcxf-label-h', isInputType(type) && hiddenValue($item, '.ybpcxf-field-label-position') !== 'hidden' ? d.labelH : 0);
            $item.attr('data-layout-ready', '1');
            updatePreview($item);
            cursorY += d.h + (isInputType(type) ? d.labelH : 0) + 2;
        });
        recalcAutoTabOrder();
    }
    function uniqueKey(base) {
        base = String(base || nextFieldKey()).replace(/[^a-zA-Z0-9_\-]/g, '_');
        var used = {};
        $canvas.find('.ybpcxf-field-key').each(function () { var k = $(this).val(); if (k) {
            used[k] = true;
        } });
        if (!used[base]) {
            return base;
        }
        var i = 2;
        while (used[base + '_' + i]) {
            i++;
        }
        return base + '_' + i;
    }
    function createItem(definition, x, y, groupId) {
        definition = $.extend(true, {}, definition || {});
        var template = $('#ybpcxf-field-template').html();
        var index = nextIndex();
        var $item = $(template.replace(/__INDEX__/g, index));
        var type = definition.type || 'text';
        var d = designerDefaults(type);
        var input = isInputType(type);
        var key = input ? uniqueKey(definition.key || nextFieldKey()) : '';
        var defaultW = Math.max(1, parseInt(definition.default_w, 10) || d.w);
        var defaultH = Math.max(1, parseInt(definition.default_h, 10) || d.h);
        var minW = Math.max(1, parseInt(definition.min_w, 10) || d.minW);
        var minH = Math.max(1, parseInt(definition.min_h, 10) || d.minH);
        var labelW = Math.max(1, parseInt(definition.label_w, 10) || d.labelW || Math.min(defaultW, 10));
        var labelH = Math.max(1, parseInt(definition.label_h, 10) || d.labelH || 2);
        var legacyLabelPosition = input ? (definition.label_position || 'top') : 'hidden';
        if (definition.hide_label) {
            legacyLabelPosition = 'hidden';
        }
        var labelVisible = input && legacyLabelPosition !== 'hidden';
        var controlX = Math.max(0, parseInt(x, 10) || 0);
        var controlY = Math.max(0, parseInt(y, 10) || 0) + (labelVisible ? labelH : 0);
        hiddenValue($item, '.ybpcxf-field-standard', definition.standard || '');
        hiddenValue($item, '.ybpcxf-field-library-id', definition.library_id || '');
        hiddenValue($item, '.ybpcxf-field-key', key);
        hiddenValue($item, '.ybpcxf-field-type', type);
        hiddenValue($item, '.ybpcxf-field-label', definition.label || (input ? (getTypeConfig(type).label || '') : ''));
        hiddenValue($item, '.ybpcxf-field-label-position', legacyLabelPosition);
        hiddenValue($item, '.ybpcxf-field-width', definition.width || '100');
        hiddenValue($item, '.ybpcxf-field-placeholder', definition.placeholder || '');
        hiddenValue($item, '.ybpcxf-field-description', definition.description || '');
        hiddenValue($item, '.ybpcxf-field-required', definition.required ? '1' : '0');
        $item.find('.ybpcxf-field-choices').val(definition.choices || '');
        $item.find('.ybpcxf-field-content').val(definition.content || '');
        hiddenValue($item, '.ybpcxf-layout-x', controlX);
        hiddenValue($item, '.ybpcxf-layout-y', controlY);
        hiddenValue($item, '.ybpcxf-layout-w', defaultW);
        hiddenValue($item, '.ybpcxf-layout-h', defaultH);
        hiddenValue($item, '.ybpcxf-min-w', Math.min(defaultW, minW));
        hiddenValue($item, '.ybpcxf-min-h', Math.min(defaultH, minH));
        hiddenValue($item, '.ybpcxf-label-x', controlX);
        hiddenValue($item, '.ybpcxf-label-y', Math.max(0, controlY - labelH));
        hiddenValue($item, '.ybpcxf-label-w', labelW);
        hiddenValue($item, '.ybpcxf-label-h', labelH);
        hiddenValue($item, '.ybpcxf-tab-order', 0);
        hiddenValue($item, '.ybpcxf-tab-manual', 0);
        hiddenValue($item, '.ybpcxf-group-id', groupId || definition.group_id || '');
        hiddenValue($item, '.ybpcxf-group-type', definition.group_type || '');
        hiddenValue($item, '.ybpcxf-group-role', definition.group_role || '');
        $item.attr('data-type-locked', (definition.standard || definition.library_id) ? '1' : '0');
        $item.attr('data-removable', definition.standard ? '0' : '1');
        $item.attr('data-layout-ready', '1');
        updatePreview($item);
        return $item;
    }
    function usedLibrary(libraryId) {
        return $canvas.find('.ybpcxf-field-library-id').filter(function () { return $(this).val() === libraryId; }).length > 0;
    }
    function addDefinitionAt(definition, x, y, groupId) {
        if (definition.library_id && usedLibrary(definition.library_id)) {
            return null;
        }
        var $item = createItem(definition, x, y, groupId);
        $canvas.append($item);
        refreshItem($item);
        var nodes = $item.children('.ybpcxf-design-node').filter(function () { return !$(this).hasClass('is-hidden-label'); }).map(function () { return $(this); }).get();
        var jqNodes = nodes.map(function (n) { return $(n); });
        if (hasCollision(jqNodes) || jqNodes.some(function ($n) { return !withinCanvas($n); })) {
            $item.remove();
            return null;
        }
        recalcAutoTabOrder();
        rebuildDynamicUI();
        commitHistory();
        setSelection([$item.children('.ybpcxf-design-control-node')[0]], $item.children('.ybpcxf-design-control-node'));
        return $item;
    }
    function addDefinitionAuto(definition) {
        var d = designerDefaults(definition.type || 'text');
        var w = Math.max(1, parseInt(definition.default_w, 10) || d.w);
        var h = Math.max(1, parseInt(definition.default_h, 10) || d.h) + (isInputType(definition.type || 'text') && !definition.hide_label ? Math.max(1, d.labelH) : 0);
        var pos = firstFreePosition(w, h, 0);
        if (!pos) {
            return null;
        }
        return addDefinitionAt(definition, pos.x, pos.y, '');
    }
    function addCompoundTemplate(templateId, x, y) {
        var template = (config.designerTemplates || {})[templateId];
        if (!template || !Array.isArray(template.fields)) {
            return;
        }
        var groupId = nextGroupId(templateId);
        var added = [];
        template.fields.forEach(function (definition) {
            if (definition.library_id && usedLibrary(definition.library_id)) {
                return;
            }
            var dx = parseInt(definition.dx, 10) || 0;
            var dy = parseInt(definition.dy, 10) || 0;
            definition = $.extend(true, {}, definition, { group_type: templateId });
            var $item = createItem(definition, x + dx, y + dy, groupId);
            $canvas.append($item);
            refreshItem($item);
            added.push($item);
        });
        var nodes = [];
        added.forEach(function ($item) {
            $item.children('.ybpcxf-design-node').filter(function () { return !$(this).hasClass('is-hidden-label'); }).each(function () { nodes.push($(this)); });
        });
        if (!added.length || hasCollision(nodes) || nodes.some(function ($n) { return !withinCanvas($n); })) {
            added.forEach(function ($item) { $item.remove(); });
            return;
        }
        recalcAutoTabOrder();
        rebuildDynamicUI();
        commitHistory();
        var controls = added.map(function ($item) { return $item.children('.ybpcxf-design-control-node')[0]; }).filter(Boolean);
        setSelection(controls, controls.length ? $(controls[0]) : null);
    }
    function paletteDefinition($button) {
        var kind = $button.data('kind');
        if (kind === 'library') {
            var id = String($button.data('library-id') || '');
            var def = (config.fieldLibrary || {})[id];
            if (!def || usedLibrary(id)) {
                return null;
            }
            return $.extend(true, {}, def, { library_id: id });
        }
        if (kind === 'type') {
            var type = String($button.data('field-type') || 'text');
            return { type: type, key: isInputType(type) ? nextFieldKey() : '', label: isInputType(type) ? (getTypeConfig(type).label || '') : (type === 'label' ? 'Label' : ''), required: 0 };
        }
        return null;
    }
    function paletteItems() {
        return $('.ybpcxf-palette-item:visible').filter(function () {
            return !$(this).prop('disabled') && $(this).data('kind') !== 'template';
        });
    }
    function selectedPaletteItems() {
        return $('.ybpcxf-palette-item.is-palette-selected:visible').filter(function () {
            return !$(this).prop('disabled') && $(this).data('kind') !== 'template';
        });
    }
    function clearPaletteSelection() {
        $('.ybpcxf-palette-item').removeClass('is-palette-selected').attr('aria-pressed', 'false');
        paletteAnchor = null;
    }
    function selectPaletteItem($item, event) {
        if (!$item.length || $item.prop('disabled')) {
            return;
        }
        if ($item.data('kind') === 'template') {
            clearPaletteSelection();
            $item.addClass('is-palette-selected').attr('aria-pressed', 'true');
            return;
        }
        var items = paletteItems().toArray();
        var index = items.indexOf($item[0]);
        if (index === -1) {
            return;
        }
        if (event && event.shiftKey && paletteAnchor !== null && paletteAnchor >= 0 && paletteAnchor < items.length) {
            if (!(event.ctrlKey || event.metaKey)) {
                $('.ybpcxf-palette-item').removeClass('is-palette-selected').attr('aria-pressed', 'false');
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
        $('.ybpcxf-palette-item').removeClass('is-palette-selected').attr('aria-pressed', 'false');
        $item.addClass('is-palette-selected').attr('aria-pressed', 'true');
        paletteAnchor = index;
    }
    function preparePaletteDragSelection($source) {
        if (!$source.length || $source.prop('disabled')) {
            return;
        }
        if ($source.data('kind') === 'template') {
            selectPaletteItem($source, null);
            return;
        }
        if (!$source.hasClass('is-palette-selected')) {
            $('.ybpcxf-palette-item').removeClass('is-palette-selected').attr('aria-pressed', 'false');
            $source.addClass('is-palette-selected').attr('aria-pressed', 'true');
            paletteAnchor = paletteItems().toArray().indexOf($source[0]);
        }
    }
    function paletteDefinitionsForDrag($source) {
        preparePaletteDragSelection($source);
        var definitions = [];
        var $sources = selectedPaletteItems();
        if (!$sources.length && $source.data('kind') !== 'template') {
            $sources = $source;
        }
        $sources.each(function () {
            var def = paletteDefinition($(this));
            if (def) {
                definitions.push(def);
            }
        });
        return definitions;
    }
    function activeDefinitionsFor($source) {
        if (activePaletteDrag && $source && $source.length && activePaletteDrag[0] === $source[0] && activePaletteDefinitions.length) {
            return activePaletteDefinitions.map(function (definition) { return $.extend(true, {}, definition); });
        }
        return paletteDefinitionsForDrag($source);
    }
    function definitionFootprint(definition) {
        var type = definition.type || 'text';
        var d = designerDefaults(type);
        var w = Math.max(1, parseInt(definition.default_w, 10) || d.w);
        var h = Math.max(1, parseInt(definition.default_h, 10) || d.h);
        var labelPosition = isInputType(type) ? (definition.label_position || 'top') : 'hidden';
        var labelH = labelPosition !== 'hidden' && !definition.hide_label ? Math.max(1, parseInt(definition.label_h, 10) || d.labelH || 2) : 0;
        return { w: w, h: h + labelH };
    }
    function addPaletteDefinitionsAt(definitions, x, y, horizontal) {
        definitions = definitions || [];
        if (!definitions.length) {
            return;
        }
        var added = [];
        var cursorX = x;
        var cursorY = y;
        var gap = 1;
        definitions.forEach(function (definition) {
            if (definition.library_id && usedLibrary(definition.library_id)) {
                return;
            }
            var footprint = definitionFootprint(definition);
            var $item = createItem(definition, cursorX, cursorY, '');
            $canvas.append($item);
            refreshItem($item);
            added.push($item);
            if (horizontal) {
                cursorX += footprint.w + gap;
            }
            else {
                cursorY += footprint.h + gap;
            }
        });
        var nodes = [];
        added.forEach(function ($item) {
            $item.children('.ybpcxf-design-node').filter(function () { return !$(this).hasClass('is-hidden-label'); }).each(function () { nodes.push($(this)); });
        });
        if (!added.length || hasCollision(nodes) || nodes.some(function ($n) { return !withinCanvas($n); })) {
            added.forEach(function ($item) { $item.remove(); });
            rebuildDynamicUI();
            return;
        }
        recalcAutoTabOrder();
        rebuildDynamicUI();
        commitHistory();
        var controls = added.map(function ($item) { return $item.children('.ybpcxf-design-control-node')[0]; }).filter(Boolean);
        setSelection(controls, controls.length ? $(controls[controls.length - 1]) : null);
    }
    function refreshPaletteAvailability() {
        $('.ybpcxf-palette-item[data-kind="library"]').each(function () {
            var $button = $(this);
            var used = usedLibrary(String($button.data('library-id') || ''));
            $button.prop('disabled', used).toggleClass('is-used', used);
        });
    }
    function initPalette() {
        var $palette = $('.ybpcxf-palette-item');
        $palette.attr('aria-pressed', 'false').each(function () {
            var $item = $(this);
            $item.attr('title', $item.attr('data-description') || config.paletteHint || '');
        });
        $palette.off('.ybpcxfPaletteSelect')
            .on('mousedown.ybpcxfPaletteSelect', function (event) {
            if (event.which !== 1 || $(this).prop('disabled')) {
                return;
            }
            var $item = $(this);
            var hasModifier = !!(event.shiftKey || event.ctrlKey || event.metaKey);
            if (!hasModifier && $item.hasClass('is-palette-selected') && selectedPaletteItems().length > 1) {
                pendingPaletteSingleSelect = $item;
                return;
            }
            pendingPaletteSingleSelect = null;
            selectPaletteItem($item, event);
        })
            .on('click.ybpcxfPaletteSelect', function (event) {
            if (suppressPaletteClick) {
                event.preventDefault();
                pendingPaletteSingleSelect = null;
                return;
            }
            if (pendingPaletteSingleSelect && pendingPaletteSingleSelect[0] === this) {
                $('.ybpcxf-palette-item').removeClass('is-palette-selected').attr('aria-pressed', 'false');
                $(this).addClass('is-palette-selected').attr('aria-pressed', 'true');
                paletteAnchor = paletteItems().toArray().indexOf(this);
            }
            pendingPaletteSingleSelect = null;
        });
        $palette.each(function () {
            var $item = $(this);
            if ($item.hasClass('ui-draggable')) {
                $item.draggable('destroy');
            }
            $item.draggable({
                cancel: false,
                cursor: 'grab',
                helper: function () {
                    var $source = $(this);
                    preparePaletteDragSelection($source);
                    var count = $source.data('kind') === 'template' ? 1 : selectedPaletteItems().length;
                    var $helper = $source.clone().removeAttr('id').removeClass('is-palette-selected').addClass('ybpcxf-palette-helper').css('width', Math.max(180, $source.outerWidth()));
                    if (count > 1) {
                        $('<span>', { 'class': 'ybpcxf-palette-helper-count', text: '×' + count }).appendTo($helper);
                    }
                    return $helper;
                },
                appendTo: 'body',
                zIndex: 100000,
                revert: 'invalid',
                distance: 4,
                start: function (event) {
                    var $source = $(this);
                    activePaletteDrag = $source;
                    activePaletteDefinitions = $source.data('kind') === 'template' ? [] : paletteDefinitionsForDrag($source).map(function (definition) { return $.extend(true, {}, definition); });
                    paletteDragHorizontal = !!event.shiftKey && activePaletteDefinitions.length > 1;
                    suppressPaletteClick = true;
                    pendingPaletteSingleSelect = null;
                    $(this).data('ybpcxf-dragging', true);
                },
                drag: function (event) {
                    paletteDragHorizontal = !!event.shiftKey && activePaletteDefinitions.length > 1;
                },
                stop: function () {
                    var self = this;
                    activePaletteDrag = null;
                    activePaletteDefinitions = [];
                    paletteDragHorizontal = false;
                    window.setTimeout(function () {
                        $(self).removeData('ybpcxf-dragging');
                        suppressPaletteClick = false;
                    }, 0);
                }
            });
        });
        $palette.off('dblclick.ybpcxfV2').on('dblclick.ybpcxfV2', function (event) {
            event.preventDefault();
            var $button = $(this);
            if ($button.prop('disabled')) {
                return;
            }
            if ($button.data('kind') === 'template') {
                var pos = firstFreePosition(30, 28, 0) || { x: 0, y: 0 };
                addCompoundTemplate(String($button.data('template-id') || ''), pos.x, pos.y);
                return;
            }
            var def = paletteDefinition($button);
            if (def) {
                addDefinitionAuto(def);
            }
        });
        if ($canvas.hasClass('ui-droppable')) {
            $canvas.droppable('destroy');
        }
        $canvas.droppable({
            accept: '.ybpcxf-palette-item:not(:disabled)',
            tolerance: 'pointer',
            drop: function (event, ui) {
                var $button = $(ui.draggable);
                var off = $canvas.offset();
                var m = metrics();
                var x = snap(event.pageX - off.left, m.x);
                var y = snap(event.pageY - off.top, m.y);
                if ($button.data('kind') === 'template') {
                    addCompoundTemplate(String($button.data('template-id') || ''), x, y);
                    return;
                }
                var definitions = activeDefinitionsFor($button);
                if (definitions.length > 1) {
                    addPaletteDefinitionsAt(definitions, x, y, paletteDragHorizontal || !!event.shiftKey);
                }
                else if (definitions.length === 1) {
                    addDefinitionAt(definitions[0], x, y, '');
                }
            }
        });
    }
    function captureSelectedGeometry() {
        var state = [];
        selectedNodes.forEach(function (el) {
            state.push({ node: el, geom: nodeGeometry($(el)), cssLeft: parseFloat($(el).css('left')) || 0, cssTop: parseFloat($(el).css('top')) || 0 });
        });
        return state;
    }
    function restoreSelectedGeometry(state) {
        (state || []).forEach(function (entry) {
            setNodeGeometry($(entry.node), entry.geom);
        });
    }
    function ensureResizeHandles($node) {
        $node.children('.ybpcxf-native-resize-handle').remove();
        ['n', 'e', 's', 'w', 'se', 'sw', 'ne', 'nw'].forEach(function (dir) {
            $('<span>', {
                'class': 'ybpcxf-native-resize-handle ybpcxf-native-resize-' + dir,
                'data-resize-dir': dir,
                'aria-hidden': 'true'
            }).appendTo($node);
        });
    }
    function refreshItem($item) {
        updatePreview($item);
        $item.children('.ybpcxf-design-node').each(function () {
            var $node = $(this);
            // The designer uses its own mouse interaction layer. Do not let jQuery UI
            // alter width/height while a node is being moved.
            if ($node.hasClass('ui-draggable') && $.fn.draggable) {
                $node.draggable('destroy');
            }
            if ($node.hasClass('ui-resizable') && $.fn.resizable) {
                $node.resizable('destroy');
            }
            ensureResizeHandles($node);
            applyNodeGeometry($node);
        });
    }
    function refreshDesigner() {
        if (!$canvas.length) {
            return;
        }
        initializeMissingLayouts();
        updateCanvasSize();
        $canvas.children('.ybpcxf-field-item').each(function () { refreshItem($(this)); });
        initPalette();
        rebuildDynamicUI();
    }
    function selectedNodeJQ() {
        return selectedNodes.map(function (el) { return $(el); });
    }
    function applyBatchGeometry(mutator) {
        var nodes = selectedNodeJQ();
        if (nodes.length < 2) {
            return;
        }
        var before = nodes.map(function ($n) { return { node: $n[0], geom: nodeGeometry($n) }; });
        mutator(nodes);
        nodes.forEach(function ($n) { applyNodeGeometry($n); });
        if (nodes.some(function ($n) { return !withinCanvas($n); }) || hasCollision(nodes)) {
            restoreSelectedGeometry(before);
            return;
        }
        recalcAutoTabOrder();
        commitHistory();
        updateGeometryProperties();
    }
    function toolbarAction(action) {
        if (action === 'undo') {
            undo();
            return;
        }
        if (action === 'redo') {
            redo();
            return;
        }
        var nodes = selectedNodeJQ();
        if (nodes.length < 2) {
            return;
        }
        applyBatchGeometry(function (items) {
            var geoms = items.map(nodeGeometry);
            if (action === 'align-left') {
                var minX = Math.min.apply(null, geoms.map(function (g) { return g.x; }));
                items.forEach(function ($n) { var g = nodeGeometry($n); g.x = minX; setNodeGeometry($n, g, true); });
            }
            else if (action === 'align-right') {
                var maxR = Math.max.apply(null, geoms.map(function (g) { return g.x + g.w; }));
                items.forEach(function ($n) { var g = nodeGeometry($n); g.x = maxR - g.w; setNodeGeometry($n, g, true); });
            }
            else if (action === 'align-top') {
                var minY = Math.min.apply(null, geoms.map(function (g) { return g.y; }));
                items.forEach(function ($n) { var g = nodeGeometry($n); g.y = minY; setNodeGeometry($n, g, true); });
            }
            else if (action === 'align-bottom') {
                var maxB = Math.max.apply(null, geoms.map(function (g) { return g.y + g.h; }));
                items.forEach(function ($n) { var g = nodeGeometry($n); g.y = maxB - g.h; setNodeGeometry($n, g, true); });
            }
            else if (action === 'same-width') {
                var w = geoms[0].w;
                items.forEach(function ($n) { var g = nodeGeometry($n), min = minGeometry($n); g.w = Math.max(min.w, w); setNodeGeometry($n, g, true); });
            }
            else if (action === 'same-height') {
                var h = geoms[0].h;
                items.forEach(function ($n) { var g = nodeGeometry($n), min = minGeometry($n); g.h = Math.max(min.h, h); setNodeGeometry($n, g, true); });
            }
            else if (action === 'distribute-h') {
                items.sort(function (a, b) { return nodeGeometry(a).x - nodeGeometry(b).x; });
                var first = nodeGeometry(items[0]), last = nodeGeometry(items[items.length - 1]);
                var totalW = items.reduce(function (sum, $n) { return sum + nodeGeometry($n).w; }, 0);
                var gap = ((last.x + last.w) - first.x - totalW) / (items.length - 1);
                var x = first.x;
                items.forEach(function ($n) { var g = nodeGeometry($n); g.x = Math.round(x); setNodeGeometry($n, g, true); x += g.w + gap; });
            }
            else if (action === 'distribute-v') {
                items.sort(function (a, b) { return nodeGeometry(a).y - nodeGeometry(b).y; });
                var firstV = nodeGeometry(items[0]), lastV = nodeGeometry(items[items.length - 1]);
                var totalH = items.reduce(function (sum, $n) { return sum + nodeGeometry($n).h; }, 0);
                var gapV = ((lastV.y + lastV.h) - firstV.y - totalH) / (items.length - 1);
                var y = firstV.y;
                items.forEach(function ($n) { var g = nodeGeometry($n); g.y = Math.round(y); setNodeGeometry($n, g, true); y += g.h + gapV; });
            }
        });
    }
    function removeSelectedFields() {
        var fields = [];
        var labelsToHide = [];
        var selectedControls = [];
        selectedNodes.forEach(function (el) {
            var $node = $(el);
            var $item = nodeField($node);
            if (nodeKind($node) === 'control') {
                selectedControls.push($item[0]);
            }
        });
        selectedNodes.forEach(function (el) {
            var $node = $(el);
            var $item = nodeField($node);
            if (nodeKind($node) === 'label' && selectedControls.indexOf($item[0]) === -1) {
                if (labelsToHide.indexOf($item[0]) === -1) {
                    labelsToHide.push($item[0]);
                }
                return;
            }
            if (nodeKind($node) !== 'control' || $item.attr('data-removable') !== '1') {
                return;
            }
            if (fields.indexOf($item[0]) === -1) {
                fields.push($item[0]);
            }
        });
        labelsToHide.forEach(function (el) {
            var $item = $(el);
            hiddenValue($item, '.ybpcxf-field-label-position', 'hidden');
            updatePreview($item);
        });
        fields.forEach(function (el) { $(el).remove(); });
        if (!fields.length && !labelsToHide.length) {
            return;
        }
        clearSelection();
        recalcAutoTabOrder();
        rebuildDynamicUI();
        commitHistory();
    }
    function serializeField($item) {
        return {
            standard: hiddenValue($item, '.ybpcxf-field-standard'), library_id: hiddenValue($item, '.ybpcxf-field-library-id'),
            type: hiddenValue($item, '.ybpcxf-field-type'), key: hiddenValue($item, '.ybpcxf-field-key'), label: hiddenValue($item, '.ybpcxf-field-label'),
            label_position: hiddenValue($item, '.ybpcxf-field-label-position'), placeholder: hiddenValue($item, '.ybpcxf-field-placeholder'),
            description: hiddenValue($item, '.ybpcxf-field-description'), required: hiddenValue($item, '.ybpcxf-field-required') === '1',
            choices: $item.find('.ybpcxf-field-choices').val() || '', content: $item.find('.ybpcxf-field-content').val() || '',
            layout_x: intValue($item, '.ybpcxf-layout-x', 0), layout_y: intValue($item, '.ybpcxf-layout-y', 0), layout_w: intValue($item, '.ybpcxf-layout-w', 18), layout_h: intValue($item, '.ybpcxf-layout-h', 4),
            label_x: intValue($item, '.ybpcxf-label-x', 0), label_y: intValue($item, '.ybpcxf-label-y', 0), label_w: intValue($item, '.ybpcxf-label-w', 8), label_h: intValue($item, '.ybpcxf-label-h', 2),
            min_w: intValue($item, '.ybpcxf-min-w', 1), min_h: intValue($item, '.ybpcxf-min-h', 1), group_id: hiddenValue($item, '.ybpcxf-group-id'), group_type: hiddenValue($item, '.ybpcxf-group-type'), group_role: hiddenValue($item, '.ybpcxf-group-role')
        };
    }
    function copySelection() {
        var seen = [];
        copyBuffer = [];
        selectedNodes.forEach(function (el) { var $item = nodeField($(el)); if (seen.indexOf($item[0]) === -1) {
            seen.push($item[0]);
            copyBuffer.push(serializeField($item));
        } });
    }
    function pasteSelection() {
        if (!copyBuffer.length) {
            return;
        }
        var groupMap = {};
        var added = [];
        copyBuffer.forEach(function (def) {
            var oldGroup = def.group_id || '';
            if (oldGroup && !groupMap[oldGroup]) {
                groupMap[oldGroup] = nextGroupId('copy');
            }
            var clone = $.extend(true, {}, def, { standard: '', library_id: '', key: isInputType(def.type) ? nextFieldKey() : '', default_w: def.layout_w, default_h: def.layout_h, min_w: def.min_w, min_h: def.min_h, group_id: oldGroup ? groupMap[oldGroup] : '' });
            var $item = createItem(clone, def.layout_x + 1, Math.max(0, def.layout_y + 2 - (clone.label_position !== 'hidden' && isInputType(clone.type) ? clone.label_h : 0)), clone.group_id);
            hiddenValue($item, '.ybpcxf-layout-y', def.layout_y + 2);
            hiddenValue($item, '.ybpcxf-label-x', def.label_x + 1);
            hiddenValue($item, '.ybpcxf-label-y', def.label_y + 2);
            hiddenValue($item, '.ybpcxf-label-w', def.label_w);
            hiddenValue($item, '.ybpcxf-label-h', def.label_h);
            $canvas.append($item);
            refreshItem($item);
            added.push($item);
        });
        var nodes = [];
        added.forEach(function ($item) { $item.children('.ybpcxf-design-node').filter(function () { return !$(this).hasClass('is-hidden-label'); }).each(function () { nodes.push($(this)); }); });
        if (nodes.some(function ($n) { return !withinCanvas($n); }) || hasCollision(nodes)) {
            added.forEach(function ($item) { $item.remove(); });
            return;
        }
        recalcAutoTabOrder();
        rebuildDynamicUI();
        commitHistory();
        var controls = added.map(function ($item) { return $item.children('.ybpcxf-design-control-node')[0]; }).filter(Boolean);
        setSelection(controls, controls.length ? $(controls[0]) : null);
    }
    function ensureCanvasResizeHandles() {
        $canvas.children('.ybpcxf-canvas-resize-handle').remove();
        ['e', 's', 'se'].forEach(function (dir) {
            $('<span>', {
                'class': 'ybpcxf-canvas-resize-handle ybpcxf-canvas-resize-' + dir,
                'data-canvas-resize-dir': dir,
                'aria-hidden': 'true'
            }).appendTo($canvas);
        });
    }
    function selectedGeometrySnapshot() {
        return selectedNodes.map(function (el) {
            return { node: el, geom: nodeGeometry($(el)) };
        });
    }
    function applyDragPreview(snapshot, dxPx, dyPx) {
        (snapshot || []).forEach(function (entry) {
            var m = metrics();
            $(entry.node).css({
                left: (entry.geom.x * m.x + dxPx) + 'px',
                top: (entry.geom.y * m.y + dyPx) + 'px',
                width: (entry.geom.w * m.x) + 'px',
                height: (entry.geom.h * m.y) + 'px'
            });
        });
    }
    function finishNodeDrag(snapshot, dxPx, dyPx) {
        var m = metrics();
        var dx = Math.round(dxPx / m.x);
        var dy = Math.round(dyPx / m.y);
        var moving = [];
        (snapshot || []).forEach(function (entry) {
            var g = {
                x: Math.max(0, entry.geom.x + dx),
                y: Math.max(0, entry.geom.y + dy),
                w: entry.geom.w,
                h: entry.geom.h
            };
            setNodeGeometry($(entry.node), g);
            moving.push($(entry.node));
        });
        if (moving.some(function ($moving) { return !withinCanvas($moving); }) || hasCollision(moving)) {
            restoreSelectedGeometry(snapshot);
            return false;
        }
        recalcAutoTabOrder();
        commitHistory();
        return true;
    }
    function resizeGeometryFromPointer(startGeom, dir, dxPx, dyPx, $node) {
        var m = metrics();
        var min = minGeometry($node);
        var dx = Math.round(dxPx / m.x);
        var dy = Math.round(dyPx / m.y);
        var g = { x: startGeom.x, y: startGeom.y, w: startGeom.w, h: startGeom.h };
        if (dir.indexOf('e') !== -1) {
            g.w = Math.max(min.w, startGeom.w + dx);
        }
        if (dir.indexOf('s') !== -1) {
            g.h = Math.max(min.h, startGeom.h + dy);
        }
        if (dir.indexOf('w') !== -1) {
            var right = startGeom.x + startGeom.w;
            g.x = Math.max(0, Math.min(right - min.w, startGeom.x + dx));
            g.w = Math.max(min.w, right - g.x);
        }
        if (dir.indexOf('n') !== -1) {
            var bottom = startGeom.y + startGeom.h;
            g.y = Math.max(0, Math.min(bottom - min.h, startGeom.y + dy));
            g.h = Math.max(min.h, bottom - g.y);
        }
        return g;
    }
    function initNativeDesignerInteractions() {
        if (!$canvas.length || $canvas.data('ybpcxf-native-bound')) {
            return;
        }
        $canvas.data('ybpcxf-native-bound', true);
        ensureCanvasResizeHandles();
        $canvas.on('mousedown.ybpcxfNative', function (event) {
            if (event.which !== 1) {
                return;
            }
            var $target = $(event.target);
            var $canvasHandle = $target.closest('.ybpcxf-canvas-resize-handle');
            if ($canvasHandle.length) {
                event.preventDefault();
                event.stopPropagation();
                var dir = String($canvasHandle.data('canvas-resize-dir') || 'se');
                var startX = event.pageX, startY = event.pageY;
                var startW = canvasWidthUnits(), startH = canvasHeightUnits();
                var m = metrics();
                $(document).on('mousemove.ybpcxfCanvasResize', function (e) {
                    var w = startW + (dir.indexOf('e') !== -1 ? (e.pageX - startX) / m.x : 0);
                    var h = startH + (dir.indexOf('s') !== -1 ? (e.pageY - startY) / m.y : 0);
                    $canvas.css({ width: Math.max(24, w) * m.x + 'px', height: Math.max(8, h) * m.y + 'px' });
                }).on('mouseup.ybpcxfCanvasResize', function (e) {
                    $(document).off('.ybpcxfCanvasResize');
                    var w = startW + (dir.indexOf('e') !== -1 ? (e.pageX - startX) / m.x : 0);
                    var h = startH + (dir.indexOf('s') !== -1 ? (e.pageY - startY) / m.y : 0);
                    $('#ybpcxf-layout-width').val(Math.min(1000, Math.max(24, Math.round(w))));
                    $('#ybpcxf-layout-height').val(Math.min(10000, Math.max(8, Math.round(h))));
                    updateCanvasSize();
                    ensureCanvasResizeHandles();
                    commitHistory();
                });
                return;
            }
            var $handle = $target.closest('.ybpcxf-native-resize-handle');
            var $node = $target.closest('.ybpcxf-design-node');
            if ($handle.length && $node.length) {
                event.preventDefault();
                event.stopPropagation();
                if (!selectionContains($node)) {
                    setSelection([$node[0]], $node);
                }
                else {
                    activeNode = $node[0];
                    $node.addClass('is-active-node');
                    showProperties($node);
                }
                var dirNode = String($handle.data('resize-dir') || 'se');
                var startNodeX = event.pageX, startNodeY = event.pageY;
                var startGeom = nodeGeometry($node);
                $(document).on('mousemove.ybpcxfNodeResize', function (e) {
                    var g = resizeGeometryFromPointer(startGeom, dirNode, e.pageX - startNodeX, e.pageY - startNodeY, $node);
                    var mm = metrics();
                    $node.css({ left: g.x * mm.x + 'px', top: g.y * mm.y + 'px', width: g.w * mm.x + 'px', height: g.h * mm.y + 'px' });
                }).on('mouseup.ybpcxfNodeResize', function (e) {
                    $(document).off('.ybpcxfNodeResize');
                    var g = resizeGeometryFromPointer(startGeom, dirNode, e.pageX - startNodeX, e.pageY - startNodeY, $node);
                    setNodeGeometry($node, g);
                    if (!withinCanvas($node) || hasCollision([$node])) {
                        setNodeGeometry($node, startGeom);
                    }
                    else {
                        commitHistory();
                    }
                    updateGeometryProperties();
                });
                return;
            }
            if ($node.length) {
                event.preventDefault();
                event.stopPropagation();
                if (selectNodeWithModifier($node, event)) {
                    return;
                }
                if (!selectionContains($node)) {
                    setSelection([$node[0]], $node);
                    selectionAnchorNode = $node[0];
                }
                else {
                    activeNode = $node[0];
                    selectionAnchorNode = $node[0];
                    $canvas.find('.ybpcxf-design-node').removeClass('is-active-node');
                    $node.addClass('is-active-node');
                    showProperties($node);
                }
                var snapshot = selectedGeometrySnapshot();
                var startDragX = event.pageX, startDragY = event.pageY;
                var moved = false;
                $(document).on('mousemove.ybpcxfNodeDrag', function (e) {
                    var dx = e.pageX - startDragX, dy = e.pageY - startDragY;
                    if (!moved && Math.abs(dx) < 2 && Math.abs(dy) < 2) {
                        return;
                    }
                    moved = true;
                    applyDragPreview(snapshot, dx, dy);
                }).on('mouseup.ybpcxfNodeDrag', function (e) {
                    $(document).off('.ybpcxfNodeDrag');
                    if (!moved) {
                        restoreSelectedGeometry(snapshot);
                        return;
                    }
                    finishNodeDrag(snapshot, e.pageX - startDragX, e.pageY - startDragY);
                    updateGeometryProperties();
                });
                return;
            }
            startMarquee(event);
        });
    }
    function startMarquee(event) {
        if ($(event.target).closest('.ybpcxf-design-node,.ui-resizable-handle').length) {
            return;
        }
        if (event.which !== 1) {
            return;
        }
        var off = $canvas.offset();
        marqueeOrigin = { x: event.pageX - off.left, y: event.pageY - off.top };
        marquee = $('<div class="ybpcxf-selection-marquee"></div>').css({ left: marqueeOrigin.x, top: marqueeOrigin.y, width: 0, height: 0 }).appendTo($canvas);
        $(document).on('mousemove.ybpcxfMarquee', function (e) {
            var x = e.pageX - off.left, y = e.pageY - off.top, left = Math.min(x, marqueeOrigin.x), top = Math.min(y, marqueeOrigin.y), w = Math.abs(x - marqueeOrigin.x), h = Math.abs(y - marqueeOrigin.y);
            marquee.css({ left: left, top: top, width: w, height: h });
        }).on('mouseup.ybpcxfMarquee', function (e) {
            $(document).off('.ybpcxfMarquee');
            var mr = { left: parseFloat(marquee.css('left')) || 0, top: parseFloat(marquee.css('top')) || 0, width: marquee.outerWidth(), height: marquee.outerHeight() };
            var nodes = [];
            $canvas.find('.ybpcxf-design-node').filter(':visible').each(function () { var $n = $(this), p = $n.position(), r = { left: p.left, top: p.top, width: $n.outerWidth(), height: $n.outerHeight() }; if (mr.left < r.left + r.width && mr.left + mr.width > r.left && mr.top < r.top + r.height && mr.top + mr.height > r.top) {
                nodes.push(this);
            } });
            marquee.remove();
            marquee = null;
            marqueeOrigin = null;
            setSelection(nodes, nodes.length ? $(nodes[nodes.length - 1]) : null);
        });
    }
    function rebuildEmailFieldSelects() {
        var options = [];
        $canvas.children('.ybpcxf-field-item').each(function () { var $item = $(this); if (hiddenValue($item, '.ybpcxf-field-type') !== 'email') {
            return;
        } var key = hiddenValue($item, '.ybpcxf-field-key'), label = hiddenValue($item, '.ybpcxf-field-label') || key; if (key) {
            options.push({ key: key, label: label });
        } });
        $('.ybpcxf-email-field-select').each(function () { var $select = $(this), selected = $select.val(), empty = $select.data('empty-label') || ''; $select.empty().append($('<option>', { value: '', text: empty })); options.forEach(function (o) { $select.append($('<option>', { value: o.key, text: o.label })); }); $select.val(selected); });
    }
    function readableTag(label, key) { label = String(label || key || '').replace(/[{}|]/g, ''); return '{' + label + '|' + key + '}'; }
    function rebuildMailTags() { var $wrap = $('.ybpcxf-dynamic-field-tags'); if (!$wrap.length) {
        return;
    } $wrap.empty(); $canvas.children('.ybpcxf-field-item').each(function () { var $item = $(this), type = hiddenValue($item, '.ybpcxf-field-type'), key = hiddenValue($item, '.ybpcxf-field-key'), label = hiddenValue($item, '.ybpcxf-field-label') || key; if (!isInputType(type) || !key) {
        return;
    } $('<button>', { type: 'button', 'class': 'button ybpcxf-insert-tag', 'data-tag': readableTag(label, key), title: '{' + key + '}', text: label }).appendTo($wrap); }); }
    function rebuildDynamicUI() { rebuildEmailFieldSelects(); rebuildMailTags(); refreshPaletteAvailability(); }
    function editorSetValue(editorId, value) { var $t = $('#' + editorId); $t.val(value || ''); if (window.tinymce) {
        var e = window.tinymce.get(editorId);
        if (e) {
            e.setContent(value || '');
        }
    } }
    function applySettings(settings) { settings = settings || {}; Object.keys(settings).forEach(function (key) { var $c = $('[name="ybpcxf_settings[' + key + ']"]'); if (!$c.length) {
        return;
    } if ($c.first().is(':checkbox')) {
        $c.prop('checked', !!settings[key]);
    }
    else {
        $c.val(settings[key]);
    } }); if (Object.prototype.hasOwnProperty.call(settings, 'confirm_html')) {
        editorSetValue('ybpcxf_confirm_html_editor', settings.confirm_html);
    } if (Object.prototype.hasOwnProperty.call(settings, 'thanks_html')) {
        editorSetValue('ybpcxf_thanks_html_editor', settings.thanks_html);
    } }
    function ensureStandardEmail() { if ($canvas.find('.ybpcxf-field-standard').filter(function () { return $(this).val() === 'email'; }).length) {
        return;
    } var def = $.extend(true, {}, config.standardEmail || {}); if (def && def.type) {
        def.standard = 'email';
        addDefinitionAuto(def);
    } }
    function applyTemplate(templateId) {
        var t = (config.formTemplates || {})[templateId];
        if (!t) {
            return;
        }
        if (!window.confirm(config.applyTemplate || 'Replace the current form?')) {
            return;
        }
        clearSelection();
        $canvas.children('.ybpcxf-field-item').remove();
        (t.fields || []).forEach(function (field) {
            var d = $.extend(true, {}, field);
            var labelVisible = isInputType(d.type || 'text') && (d.label_position || 'top') !== 'hidden' && (parseInt(d.label_w, 10) || 0) > 0 && (parseInt(d.label_h, 10) || 0) > 0;
            var labelH = labelVisible ? (parseInt(d.label_h, 10) || designerDefaults(d.type || 'text').labelH) : 0;
            var $item = createItem(d, parseInt(d.layout_x, 10) || 0, Math.max(0, (parseInt(d.layout_y, 10) || 0) - labelH), d.group_id || '');
            hiddenValue($item, '.ybpcxf-layout-x', parseInt(d.layout_x, 10) || 0);
            hiddenValue($item, '.ybpcxf-layout-y', parseInt(d.layout_y, 10) || 0);
            hiddenValue($item, '.ybpcxf-layout-w', Math.max(1, parseInt(d.layout_w, 10) || parseInt(d.default_w, 10) || 1));
            hiddenValue($item, '.ybpcxf-layout-h', Math.max(1, parseInt(d.layout_h, 10) || parseInt(d.default_h, 10) || 1));
            hiddenValue($item, '.ybpcxf-label-x', parseInt(d.label_x, 10) || 0);
            hiddenValue($item, '.ybpcxf-label-y', parseInt(d.label_y, 10) || 0);
            hiddenValue($item, '.ybpcxf-label-w', Math.max(0, parseInt(d.label_w, 10) || 0));
            hiddenValue($item, '.ybpcxf-label-h', Math.max(0, parseInt(d.label_h, 10) || 0));
            hiddenValue($item, '.ybpcxf-tab-order', Math.max(0, parseInt(d.tab_order, 10) || 0));
            hiddenValue($item, '.ybpcxf-tab-manual', d.tab_manual ? '1' : '0');
            $canvas.append($item);
        });
        if (t.layout) {
            $('#ybpcxf-layout-width').val(Math.max(24, parseInt(t.layout.width, 10) || 48));
            $('#ybpcxf-layout-height').val(Math.max(8, parseInt(t.layout.height, 10) || 40));
            $('#ybpcxf-layout-recommended-width').val(Math.max(24, parseInt(t.layout.recommended_width, 10) || 48));
            $('#ybpcxf-layout-revision').val(parseInt(t.layout.revision, 10) || 5);
        }
        ensureStandardEmail();
        applySettings(t.settings || {});
        if (Object.prototype.hasOwnProperty.call(t, 'page_content')) {
            editorSetValue('ybpcxf_page_content_editor', t.page_content);
        }
        $('#ybpcxf-template-slug').val(t.slug || '');
        recalcAutoTabOrder();
        rebuildDynamicUI();
        updateCanvasSize();
        commitHistory();
    }
    function bindProperties() {
        $('#ybpcxf-prop-type').on('change', function () { if (!activeNode) {
            return;
        } var $item = nodeField($(activeNode)), type = $(this).val(); if ($item.attr('data-type-locked') === '1') {
            return;
        } hiddenValue($item, '.ybpcxf-field-type', type); if (isInputType(type)) {
            if (!hiddenValue($item, '.ybpcxf-field-key')) {
                hiddenValue($item, '.ybpcxf-field-key', nextFieldKey());
            }
        }
        else {
            hiddenValue($item, '.ybpcxf-field-key', '');
            hiddenValue($item, '.ybpcxf-field-label-position', 'hidden');
        } var d = designerDefaults(type); hiddenValue($item, '.ybpcxf-min-w', d.minW); hiddenValue($item, '.ybpcxf-min-h', d.minH); updatePreview($item); refreshItem($item); recalcAutoTabOrder(); rebuildDynamicUI(); showProperties($(activeNode)); scheduleHistoryCommit(); });
        $('#ybpcxf-prop-label').on('input', function () { if (!activeNode) {
            return;
        } var $item = nodeField($(activeNode)); hiddenValue($item, '.ybpcxf-field-label', $(this).val()); updatePreview($item); rebuildDynamicUI(); scheduleHistoryCommit(); });
        $('#ybpcxf-prop-label-visible').on('change', function () { if (!activeNode) {
            return;
        } var $item = nodeField($(activeNode)); hiddenValue($item, '.ybpcxf-field-label-position', $(this).is(':checked') ? 'top' : 'hidden'); updatePreview($item); refreshItem($item); scheduleHistoryCommit(); });
        $('#ybpcxf-prop-required').on('change', function () { if (!activeNode) {
            return;
        } var $item = nodeField($(activeNode)); hiddenValue($item, '.ybpcxf-field-required', $(this).is(':checked') ? '1' : '0'); updatePreview($item); scheduleHistoryCommit(); });
        $('#ybpcxf-prop-placeholder').on('input', function () { if (!activeNode) {
            return;
        } var $item = nodeField($(activeNode)); hiddenValue($item, '.ybpcxf-field-placeholder', $(this).val()); updatePreview($item); scheduleHistoryCommit(); });
        $('#ybpcxf-prop-description').on('input', function () { if (!activeNode) {
            return;
        } hiddenValue(nodeField($(activeNode)), '.ybpcxf-field-description', $(this).val()); scheduleHistoryCommit(); });
        $('#ybpcxf-prop-choices').on('input', function () { if (!activeNode) {
            return;
        } nodeField($(activeNode)).find('.ybpcxf-field-choices').val($(this).val()); scheduleHistoryCommit(); });
        $('#ybpcxf-prop-content').on('input', function () { if (!activeNode) {
            return;
        } var $item = nodeField($(activeNode)); $item.find('.ybpcxf-field-content').val($(this).val()); updatePreview($item); scheduleHistoryCommit(); });
        $('#ybpcxf-prop-x,#ybpcxf-prop-y,#ybpcxf-prop-w,#ybpcxf-prop-h').on('change', function () { if (!activeNode) {
            return;
        } var $node = $(activeNode), before = nodeGeometry($node), g = { x: Math.max(0, parseInt($('#ybpcxf-prop-x').val(), 10) || 0), y: Math.max(0, parseInt($('#ybpcxf-prop-y').val(), 10) || 0), w: Math.max(1, parseInt($('#ybpcxf-prop-w').val(), 10) || 1), h: Math.max(1, parseInt($('#ybpcxf-prop-h').val(), 10) || 1) }, min = minGeometry($node); g.w = Math.max(min.w, g.w); g.h = Math.max(min.h, g.h); setNodeGeometry($node, g); if (!withinCanvas($node) || hasCollision([$node])) {
            setNodeGeometry($node, before);
        }
        else {
            recalcAutoTabOrder();
            commitHistory();
        } showProperties($node); });
        $('#ybpcxf-prop-tab-order').on('change', function () { if (!activeNode) {
            return;
        } var $item = nodeField($(activeNode)), order = Math.max(1, parseInt($(this).val(), 10) || 1); hiddenValue($item, '.ybpcxf-tab-order', order); hiddenValue($item, '.ybpcxf-tab-manual', '1'); recalcAutoTabOrder(); showProperties($(activeNode)); commitHistory(); });
        $('#ybpcxf-tab-order-auto').on('click', function () { if (!activeNode) {
            return;
        } var $item = nodeField($(activeNode)); hiddenValue($item, '.ybpcxf-tab-manual', '0'); recalcAutoTabOrder(); showProperties($(activeNode)); commitHistory(); });
        $('#ybpcxf-prop-remove').on('click', removeSelectedFields);
    }
    function bindGlobalUI() {
        $('.ybpcxf-editor-tabs').on('click', '.ybpcxf-tab', function () { var tab = $(this).data('ybpcxf-tab'); $('.ybpcxf-tab').removeClass('is-active').attr('aria-selected', 'false'); $(this).addClass('is-active').attr('aria-selected', 'true'); $('.ybpcxf-tab-panel').removeClass('is-active').prop('hidden', true); $('.ybpcxf-tab-panel[data-ybpcxf-panel="' + tab + '"]').addClass('is-active').prop('hidden', false); try {
            window.sessionStorage.setItem('ybpcxfActiveTab', tab);
        }
        catch (e) { } window.setTimeout(function () { updateCanvasSize(); }, 0); });
        $('#ybpcxf-apply-template').on('click', function () { applyTemplate($('#ybpcxf-template-select').val()); });
        function syncNewFieldSizeInputs() { var type = $('#ybpcxf-new-field-type').val() || 'text', d = designerDefaults(type); $('#ybpcxf-new-field-w').val(d.w); $('#ybpcxf-new-field-h').val(d.h); $('#ybpcxf-new-field-min-w').val(d.minW); $('#ybpcxf-new-field-min-h').val(d.minH); }
        $('#ybpcxf-new-field-type').on('change', syncNewFieldSizeInputs);
        syncNewFieldSizeInputs();
        $('#ybpcxf-add-field').on('click', function () { var type = $('#ybpcxf-new-field-type').val(), d = designerDefaults(type), w = Math.max(1, parseInt($('#ybpcxf-new-field-w').val(), 10) || d.w), h = Math.max(1, parseInt($('#ybpcxf-new-field-h').val(), 10) || d.h), minW = Math.max(1, parseInt($('#ybpcxf-new-field-min-w').val(), 10) || d.minW), minH = Math.max(1, parseInt($('#ybpcxf-new-field-min-h').val(), 10) || d.minH), def = { type: type, key: isInputType(type) ? nextFieldKey() : '', label: isInputType(type) ? (getTypeConfig(type).label || '') : '', default_w: w, default_h: h, min_w: Math.min(w, minW), min_h: Math.min(h, minH) }; addDefinitionAuto(def); });
        $('#ybpcxf-palette-search').on('input', function () { var needle = String($(this).val() || '').toLowerCase(); $('.ybpcxf-palette-item').each(function () { var text = String($(this).text() || '').toLowerCase(); $(this).toggle(!needle || text.indexOf(needle) !== -1); }); });
        $('.ybpcxf-designer-toolbar').on('click', '[data-designer-action]', function () { toolbarAction(String($(this).data('designer-action') || '')); });
        initNativeDesignerInteractions();
        $(document).on('keydown.ybpcxfV2', function (event) { var tag = (event.target.tagName || '').toLowerCase(), editing = tag === 'input' || tag === 'textarea' || tag === 'select' || event.target.isContentEditable; if (editing) {
            return;
        } var mod = event.ctrlKey || event.metaKey; if (mod && event.key.toLowerCase() === 'z') {
            event.preventDefault();
            if (event.shiftKey) {
                redo();
            }
            else {
                undo();
            }
            return;
        } if (mod && event.key.toLowerCase() === 'y') {
            event.preventDefault();
            redo();
            return;
        } if (mod && event.key.toLowerCase() === 'c') {
            event.preventDefault();
            copySelection();
            return;
        } if (mod && event.key.toLowerCase() === 'v') {
            event.preventDefault();
            pasteSelection();
            return;
        } if (mod && event.key.toLowerCase() === 'a' && $canvas.length) {
            event.preventDefault();
            setSelection($canvas.find('.ybpcxf-design-node:visible').toArray(), null);
            return;
        } if (event.key === 'Delete' || event.key === 'Backspace') {
            event.preventDefault();
            removeSelectedFields();
        } });
        $(window).on('resize.ybpcxfV2', function () { updateCanvasSize(); });
        $(document).on('focus', '.ybpcxf-mail-template', function () { lastMailTarget = this; });
        $(document).on('click', '.ybpcxf-insert-tag', function () { var tag = $(this).data('tag'); if (!lastMailTarget) {
            lastMailTarget = document.querySelector('.ybpcxf-mail-template');
        } if (!lastMailTarget) {
            return;
        } var el = lastMailTarget, start = typeof el.selectionStart === 'number' ? el.selectionStart : el.value.length, end = typeof el.selectionEnd === 'number' ? el.selectionEnd : el.value.length; el.value = el.value.substring(0, start) + tag + el.value.substring(end); el.focus(); el.selectionStart = el.selectionEnd = start + tag.length; });
        $(document).on('click', '.ybpcxf-insert-editor-tag', function () { var tag = $(this).data('tag') || '', editorId = $(this).data('editor') || ''; if (!tag || !editorId) {
            return;
        } if (window.tinymce) {
            var editor = window.tinymce.get(editorId);
            if (editor && !editor.isHidden()) {
                editor.focus();
                editor.execCommand('mceInsertContent', false, tag);
                return;
            }
        } var el = document.getElementById(editorId); if (!el) {
            return;
        } var start = typeof el.selectionStart === 'number' ? el.selectionStart : el.value.length, end = typeof el.selectionEnd === 'number' ? el.selectionEnd : el.value.length; el.value = el.value.substring(0, start) + tag + el.value.substring(end); el.focus(); el.selectionStart = el.selectionEnd = start + tag.length; });
        $(document).on('click', '.ybpcxf-delete-button', function (event) { var message = $(this).data('confirm') || ''; if (message && !window.confirm(message)) {
            event.preventDefault();
        } });
    }
    if (!$canvas.length) {
        bindGlobalUI();
        return;
    }
    bindProperties();
    bindGlobalUI();
    refreshDesigner();
    commitHistory();
    try {
        var storedTab = window.sessionStorage.getItem('ybpcxfActiveTab');
        if (storedTab && $('.ybpcxf-tab[data-ybpcxf-tab="' + storedTab + '"]').length) {
            $('.ybpcxf-tab[data-ybpcxf-tab="' + storedTab + '"]').trigger('click');
        }
    }
    catch (e) { }
})(jQuery);
