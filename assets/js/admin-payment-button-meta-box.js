(function ($) {
	'use strict';

	var cfg = window.artLmsPaymentButtonMetaBox || {};
	var metaKeys = cfg.metaKeys || {};
	var REQUIRED_NOTICE_ID = 'art-lms-payment-button-required';
	var savedState = '';
	var allowNavigation = false;
	var isSubmittingSave = false;
	var userMadeChanges = false;
	var paymentButtonEditorInitialized = false;
	var validationAttempted = false;

	function normalizeIntegerInput(value) {
		var normalized = String(value == null ? '' : value)
			.replace(/[\s\u00a0]/g, '')
			.replace(',', '.');

		if (normalized === '' || isNaN(normalized)) {
			return value == null ? '' : String(value);
		}

		return String(Math.round(Number(normalized)));
	}

	function formatNumInput($input) {
		if (!$input || !$input.length) {
			return;
		}

		var raw = $.trim($input.val() || '');

		if (!raw) {
			return;
		}

		$input.val(normalizeIntegerInput(raw));
	}

	function getAllMetaBoxes() {
		return $('.art-lms-payment-button-meta-box');
	}

	function getVisibleMetaBox() {
		var $activeBox = $(document.activeElement).closest('.art-lms-payment-button-meta-box');

		if ($activeBox.length && $activeBox.is(':visible')) {
			return $activeBox.first();
		}

		var $visible = getAllMetaBoxes().filter(function () {
			return $(this).is(':visible') && $(this).width() > 0;
		});

		if ($visible.length) {
			return $visible.first();
		}

		return getAllMetaBoxes().first();
	}

	/**
	 * Read a named field across duplicate meta-box copies.
	 * Never use #id selectors here — duplicate IDs break jQuery/DOM lookups.
	 *
	 * @param {string} fieldName Input/select name attribute.
	 * @return {string}
	 */
	function getNamedFieldValue(fieldName) {
		var active = document.activeElement;

		if (active && active.getAttribute && active.getAttribute('name') === fieldName) {
			var activeVal = $.trim(active.value || '');

			if (activeVal) {
				return activeVal;
			}
		}

		var best = '';
		var boxes = document.querySelectorAll('.art-lms-payment-button-meta-box');

		for (var i = 0; i < boxes.length; i++) {
			var field = boxes[i].querySelector('[name="' + fieldName + '"]');

			if (!field) {
				continue;
			}

			var val = $.trim(field.value || '');

			if (!val) {
				continue;
			}

			best = val;

			if (field.offsetParent !== null) {
				return val;
			}
		}

		if (best) {
			return best;
		}

		$('[name="' + fieldName + '"]').each(function () {
			var $field = $(this);
			var val = $.trim($field.val() || '');

			if (!val) {
				return;
			}

			best = val;

			if ($field.is(':visible')) {
				return false;
			}
		});

		if (best) {
			return best;
		}

		if (window.wp && wp.data && metaKeys) {
			var metaKeyMap = {
				art_lms_product_name: metaKeys.productName,
				art_lms_compare_price: metaKeys.comparePrice,
				art_lms_price: metaKeys.price,
				art_lms_access_mode: null,
			};
			var metaKey = metaKeyMap[fieldName];
			var editor = wp.data.select('core/editor');

			if (metaKey && editor && editor.getEditedPostAttribute) {
				var meta = editor.getEditedPostAttribute('meta') || {};
				var metaVal = meta[metaKey];

				if (metaVal !== undefined && metaVal !== null && String(metaVal).trim() !== '') {
					return $.trim(String(metaVal));
				}
			}
		}

		return '';
	}

	/**
	 * @deprecated Use getNamedFieldValue — kept as thin wrapper for call sites.
	 * @param {string} fieldSelector Legacy "#id" or ".class" selector.
	 * @return {string}
	 */
	function getMetaBoxFieldValue(fieldSelector) {
		var nameMap = {
			'#art_lms_product_name': 'art_lms_product_name',
			'#art_lms_compare_price': 'art_lms_compare_price',
			'#art_lms_price': 'art_lms_price',
			'#art_lms_access_days_custom': 'art_lms_access_days_custom',
			'.art-lms-access-mode': 'art_lms_access_mode',
		};

		if (nameMap[fieldSelector]) {
			return getNamedFieldValue(nameMap[fieldSelector]);
		}

		var best = '';

		getAllMetaBoxes().each(function () {
			var candidate = $.trim($(this).find(fieldSelector).first().val() || '');

			if (candidate) {
				best = candidate;
				return false;
			}
		});

		return best;
	}

	function syncMetaFieldAcrossBoxes($source) {
		var name = $source.attr('name');

		if (!name) {
			return;
		}

		var val = $source.val();

		$('[name="' + name + '"]')
			.not($source)
			.each(function () {
				if ($(this).val() !== val) {
					$(this).val(val);
				}
			});
	}

	function getVisibleStatusMetaBox() {
		var $visible = $('.art-lms-payment-button-status').filter(function () {
			return $(this).is(':visible') && $(this).width() > 0;
		});

		if ($visible.length) {
			return $visible.first();
		}

		return $('.art-lms-payment-button-status').first();
	}

	function getButtonEnabledState() {
		return getVisibleStatusMetaBox().find('input[name="art_lms_button_enabled"]:checked').val() === '1' ? '1' : '0';
	}

	function getInitialStateRaw() {
		var $json = getVisibleMetaBox().find('#art_lms_payment_button_initial_state');

		if (!$json.length) {
			$json = $('#art_lms_payment_button_initial_state').first();
		}

		if (!$json.length) {
			return '';
		}

		return $json.text() || '';
	}

	function markUserChanged() {
		userMadeChanges = true;
	}

	function resetUserChanges() {
		userMadeChanges = false;
		updateSavedStateFromForm();
	}

	function captureStableBaseline() {
		savedState = collectFormState();

		var $json = getVisibleMetaBox().find('#art_lms_payment_button_initial_state');

		if ($json.length) {
			$json.text(savedState);
		}

		userMadeChanges = false;
	}

	function getSavedState() {
		if (savedState) {
			return savedState;
		}

		savedState = getInitialStateRaw();
		return savedState;
	}

	function updateSavedStateFromForm() {
		var current = collectFormState();

		savedState = current;

		$('#art_lms_payment_button_initial_state').text(current);
	}

	function getTitleFromDom(doc) {
		doc = doc || document;

		var titleInput = doc.querySelector('.editor-post-title__input, #title, #post-title-0');

		if (!titleInput) {
			return '';
		}

		if (typeof titleInput.value === 'string' && titleInput.value !== '') {
			return $.trim(titleInput.value);
		}

		return $.trim(titleInput.textContent || titleInput.innerText || '');
	}

	function getEditedTitle() {
		var title = '';

		if (window.wp && wp.data && wp.data.select('core/editor')) {
			try {
				title = $.trim(wp.data.select('core/editor').getEditedPostAttribute('title') || '');
			} catch (error) {
				title = '';
			}
		}

		if (title) {
			return title;
		}

		title = getTitleFromDom(document);

		if (title) {
			return title;
		}

		// Block editor may keep the title inside the canvas iframe.
		$('iframe').each(function () {
			if (title) {
				return false;
			}

			try {
				if (this.contentDocument) {
					title = getTitleFromDom(this.contentDocument);
				}
			} catch (error) {
				// Cross-origin iframe — ignore.
			}
		});

		if (title) {
			return title;
		}

		return $.trim($('#title').val() || '');
	}

	function collectFormState() {
		return JSON.stringify({
			title: getEditedTitle(),
			productName: getNamedFieldValue('art_lms_product_name'),
			comparePrice: getNamedFieldValue('art_lms_compare_price'),
			price: getNamedFieldValue('art_lms_price'),
			accessMode: String(getNamedFieldValue('art_lms_access_mode') || '0'),
			accessDaysCustom: String(getNamedFieldValue('art_lms_access_days_custom') || '30'),
			materialIds: getSelectedMaterialIds(),
			materialAccess: getMaterialAccessState(),
			enabled: getButtonEnabledState(),
		});
	}

	function isFormDirty() {
		if (allowNavigation || isSubmittingSave || !userMadeChanges) {
			return false;
		}

		if (window.wp && wp.data && wp.data.select('core/editor')) {
			var editor = wp.data.select('core/editor');

			if (editor.isSavingPost && editor.isSavingPost()) {
				return false;
			}

			if (editor.isAutosavingPost && editor.isAutosavingPost()) {
				return false;
			}
		}

		var saved = getSavedState();

		if (!saved) {
			return false;
		}

		return collectFormState() !== saved;
	}

	function markSaveInProgress() {
		isSubmittingSave = true;
		pushMetaToEditor();
		updateSavedStateFromForm();
	}

	function bindSaveButtons() {
		var saveButtonSelector = [
			'.editor-post-publish-button',
			'.editor-post-publish-button__button',
			'.editor-post-save-draft',
			'.editor-post-switch-to-draft',
			'.editor-post-publish-panel__toggle',
			'.entities-saved-states .components-button.is-primary',
			'#publish',
			'#save-post',
			'input[name="save"]',
		].join(', ');

		document.addEventListener(
			'click',
			function (event) {
				var target = event.target;

				if (!target || !target.closest || !target.closest(saveButtonSelector)) {
					return;
				}

				if (!shouldBlockPaymentButtonSave()) {
					return;
				}

				event.preventDefault();
				event.stopPropagation();
				event.stopImmediatePropagation();
				showRequiredFieldsFeedback();
			},
			true
		);

		$(document).on('click', saveButtonSelector, function (event) {
			if (!shouldBlockPaymentButtonSave()) {
				markSaveInProgress();
				return;
			}

			event.preventDefault();
			showRequiredFieldsFeedback();
			return false;
		});
	}

	function confirmLeave() {
		if (!isFormDirty()) {
			return true;
		}

		return window.confirm(
			(cfg.strings && cfg.strings.unsavedChanges) ||
				'Есть несохранённые изменения. Выйти без сохранения?'
		);
	}

	function bindUnsavedGuards() {
		$(window).on('beforeunload', function (event) {
			if (!isFormDirty()) {
				return;
			}

			event.preventDefault();
			event.returnValue = (cfg.strings && cfg.strings.unsavedWarning) || '';
			return event.returnValue;
		});

		$(document).on('click', '.art-lms-payment-button-back', function (event) {
			if (!confirmLeave()) {
				event.preventDefault();
			}
		});

		$(document).on('click', '#adminmenu a, .subsubsub a, .wrap .page-title-action', function (event) {
			if (allowNavigation || !isFormDirty()) {
				return;
			}

			var href = $(this).attr('href');

			if (!href || href.indexOf('#') === 0 || href.indexOf('javascript:') === 0) {
				return;
			}

			if (!confirmLeave()) {
				event.preventDefault();
			}
		});
	}

	function bindSaveStateReset() {
		if (!window.wp || !wp.data || !wp.data.subscribe) {
			return;
		}

		var wasSaving = false;

		wp.data.subscribe(function () {
			var editor = wp.data.select('core/editor');

			if (!editor || !editor.isSavingPost) {
				return;
			}

			var isSaving = editor.isSavingPost();
			var isAutosaving = editor.isAutosavingPost ? editor.isAutosavingPost() : false;

			if (isSaving && !wasSaving) {
				markSaveInProgress();
			}

			if (wasSaving && !isSaving && !isAutosaving) {
				isSubmittingSave = false;
				pushMetaToEditor();
				resetUserChanges();
			}

			wasSaving = isSaving;
		});
	}

	function getAccessScope() {
		return getNamedFieldValue('art_lms_access_mode') === 'per_material' ? 'per_material' : 'shared';
	}

	function getSharedAccessDaysSeed() {
		var $root = getVisibleMetaBox();
		var stored = parseInt($root.attr('data-shared-access-days') || '0', 10);

		if (!isNaN(stored) && stored >= 0 && getAccessScope() === 'per_material') {
			return stored;
		}

		return resolveAccessDaysFromMode(
			getNamedFieldValue('art_lms_access_mode'),
			getNamedFieldValue('art_lms_access_days_custom')
		);
	}

	function rememberSharedAccessDays() {
		if (getAccessScope() === 'per_material') {
			return;
		}

		var days = resolveAccessDaysFromMode(
			getNamedFieldValue('art_lms_access_mode'),
			getNamedFieldValue('art_lms_access_days_custom')
		);

		getAllMetaBoxes().attr('data-shared-access-days', String(days));
	}

	function toggleAccessCustomField() {
		getAllMetaBoxes().each(function () {
			var $root = $(this);
			var mode = $root.find('.art-lms-access-mode').val();
			var isCustom = mode === 'custom';
			var $wrap = $root.find('.art-lms-access-days-custom-wrap');

			$wrap.prop('hidden', !isCustom);

			if (isCustom) {
				$wrap.removeAttr('hidden');
				$wrap.show();
			} else {
				$wrap.attr('hidden', 'hidden');
				$wrap.hide();
			}
		});
	}

	function toggleMaterialAccessCustomField($select) {
		var $wrap = $select.closest('.art-lms-material-picker__access').find('.art-lms-material-access-custom-wrap');
		var isCustom = $select.val() === 'custom';

		$wrap.prop('hidden', !isCustom);

		if (isCustom) {
			$wrap.removeAttr('hidden');
		} else {
			$wrap.attr('hidden', 'hidden');
		}
	}

	function toggleAccessScopeUi() {
		var scope = getAccessScope();
		var isPerMaterial = scope === 'per_material';

		getAllMetaBoxes().each(function () {
			var $root = $(this);

			$root.attr('data-access-scope', scope);
			$root.find('.art-lms-access-mode-desc--shared').prop('hidden', isPerMaterial);
			$root.find('.art-lms-access-mode-desc--per-material').prop('hidden', !isPerMaterial);
			$root.find('.art-lms-material-picker').toggleClass('is-per-material-access', isPerMaterial);
		});

		toggleAccessCustomField();
	}

	function resolveAccessDaysFromMode(mode, custom) {
		if (mode === 'per_material') {
			return 0;
		}

		if (mode === 'custom') {
			return parseInt(custom, 10) || 1;
		}

		return parseInt(mode, 10) || 0;
	}

	function resolveAccessDays() {
		if (getAccessScope() === 'per_material') {
			return getSharedAccessDaysSeed();
		}

		return resolveAccessDaysFromMode(
			getNamedFieldValue('art_lms_access_mode'),
			getNamedFieldValue('art_lms_access_days_custom')
		);
	}

	function resolveAccessModeFromDays(days) {
		var presets = cfg.accessPresets || [];
		var value = String(parseInt(days, 10) || 0);
		var i;

		for (i = 0; i < presets.length; i++) {
			if (String(presets[i].value) === value) {
				return { mode: value, custom: 30 };
			}
		}

		return { mode: 'custom', custom: Math.max(1, parseInt(days, 10) || 30) };
	}

	function getMaterialAccessState() {
		var state = {};
		var seen = {};

		$('.art-lms-material-picker__item').each(function () {
			var $item = $(this);
			var id = parseInt($item.attr('data-material-id') || $item.data('material-id') || 0, 10) || 0;

			if (!id || seen[id]) {
				return;
			}

			seen[id] = true;

			var mode = String($item.find('.art-lms-material-access-mode').val() || '0');
			var custom = String($item.find('.art-lms-material-access-days-custom').val() || '30');

			state[String(id)] = {
				mode: mode,
				custom: custom,
				days: resolveAccessDaysFromMode(mode, custom),
			};
		});

		return state;
	}

	function getMaterialAccessDaysMap() {
		var state = getMaterialAccessState();
		var map = {};
		var id;

		Object.keys(state).forEach(function (key) {
			id = parseInt(key, 10) || 0;

			if (id) {
				map[String(id)] = state[key].days;
			}
		});

		return map;
	}

	function seedMaterialAccessFromShared() {
		var sharedDays = getSharedAccessDaysSeed();
		var resolved = resolveAccessModeFromDays(sharedDays);

		$('.art-lms-material-picker__item').each(function () {
			var $item = $(this);
			var $select = $item.find('.art-lms-material-access-mode');
			var $custom = $item.find('.art-lms-material-access-days-custom');

			if (!$select.length) {
				return;
			}

			$select.val(resolved.mode);
			$custom.val(String(resolved.custom));
			toggleMaterialAccessCustomField($select);
		});
	}

	function buildMaterialAccessControls(materialId, days) {
		var presets = cfg.accessPresets || [];
		var resolved = resolveAccessModeFromDays(days);
		var id = String(materialId);
		var $wrap = $('<span>', { class: 'art-lms-material-picker__access' });
		var $select = $('<select>', {
			class: 'art-lms-material-access-mode',
			name: 'art_lms_material_access_mode[' + id + ']',
			id: 'art_lms_material_access_mode_' + id,
		});
		var $customWrap = $('<span>', { class: 'art-lms-material-access-custom-wrap' });
		var hintId = 'art_lms_material_access_days_hint_' + id;
		var $custom = $('<input>', {
			type: 'number',
			class: 'small-text art-lms-material-access-days-custom',
			name: 'art_lms_material_access_days_custom[' + id + ']',
			id: 'art_lms_material_access_days_custom_' + id,
			value: String(resolved.custom),
			min: 1,
			'aria-describedby': hintId,
		});
		var $suffix = $('<span>', {
			class: 'art-lms-material-access-days-suffix',
			id: hintId,
			text: (cfg.strings && cfg.strings.daysSuffix) || 'дн.',
		});

		presets.forEach(function (preset) {
			$select.append(
				$('<option>', {
					value: String(preset.value),
					text: preset.label,
					selected: String(preset.value) === resolved.mode,
				})
			);
		});

		if (resolved.mode !== 'custom') {
			$customWrap.attr('hidden', 'hidden');
		}

		$customWrap.append($custom).append($suffix);
		$wrap.append($select).append($customWrap);

		return $wrap;
	}

	function getMaterialCatalog() {
		var $json = getVisibleMetaBox().find('.art-lms-material-catalog, #art_lms_material_catalog');

		if (!$json.length) {
			$json = $('.art-lms-material-catalog, #art_lms_material_catalog').first();
		}

		if (!$json.length) {
			return {};
		}

		try {
			return JSON.parse($json.text() || '{}');
		} catch (error) {
			return {};
		}
	}

	function getSelectedMaterialIds() {
		var ids = [];
		var seen = {};

		function pushId(raw) {
			var id = parseInt(raw, 10) || 0;

			if (id && !seen[id]) {
				seen[id] = true;
				ids.push(id);
			}
		}

		// Any selected row (jQuery may store data-material-id only in .data(), not as HTML attr).
		$('.art-lms-material-picker__selected li').each(function () {
			var $item = $(this);

			if ($item.hasClass('art-lms-material-picker__empty')) {
				return;
			}

			pushId(
				$item.attr('data-material-id') ||
					$item.data('material-id') ||
					$item.find('input[type="hidden"]').first().val()
			);
		});

		if (ids.length) {
			return ids;
		}

		document.querySelectorAll('.art-lms-material-picker__item').forEach(function (item) {
			pushId(item.getAttribute('data-material-id'));
			var hidden = item.querySelector('input[type="hidden"]');

			if (hidden) {
				pushId(hidden.value);
			}
		});

		if (ids.length) {
			return ids;
		}

		// Native + jQuery name selectors (brackets need care in CSS selectors).
		document.querySelectorAll('.art-lms-material-picker__selected input[type="hidden"]').forEach(function (input) {
			pushId(input.value);
		});

		$('input[name="art_lms_material_ids\\[\\]"], input[name="art_lms_material_ids[]"]').each(function () {
			pushId($(this).val());
		});

		if (ids.length) {
			return ids;
		}

		if (!window.wp || !wp.data || !metaKeys.materialIds) {
			return ids;
		}

		var editor = wp.data.select('core/editor');

		if (!editor || !editor.getEditedPostAttribute) {
			return ids;
		}

		var meta = editor.getEditedPostAttribute('meta') || {};
		var raw = meta[metaKeys.materialIds];

		if (!Array.isArray(raw)) {
			return ids;
		}

		raw.forEach(pushId);

		return ids;
	}

	function hasSelectedMaterials() {
		if (getSelectedMaterialIds().length > 0) {
			return true;
		}

		if (document.querySelectorAll('.art-lms-material-picker__item').length > 0) {
			return true;
		}

		// Last-resort visual check: list has a real item row.
		return (
			$('.art-lms-material-picker__selected li')
				.not('.art-lms-material-picker__empty')
				.filter(function () {
					return $.trim($(this).text() || '') !== '';
				}).length > 0
		);
	}

	function materialsRequiredForSave() {
		return !!cfg.requireMaterials;
	}

	function getRequiredFieldMessages() {
		return {
			title: (cfg.strings && cfg.strings.titleRequired) || 'Укажите заголовок платёжной кнопки.',
			productName: (cfg.strings && cfg.strings.productNameRequired) || 'Укажите название продукта.',
			price: (cfg.strings && cfg.strings.priceRequired) || 'Укажите цену.',
			materials: (cfg.strings && cfg.strings.materialsRequired) || 'Добавьте хотя бы один материал, прежде чем сохранять платёжную кнопку.',
		};
	}

	function getRequiredFieldState() {
		return {
			title: getEditedTitle(),
			productName: getNamedFieldValue('art_lms_product_name'),
			price: getNamedFieldValue('art_lms_price'),
			materialIds: getSelectedMaterialIds(),
			hasMaterials: hasSelectedMaterials(),
		};
	}

	function getMissingRequiredFields(state) {
		var messages = getRequiredFieldMessages();
		var current = state || getRequiredFieldState();
		var missing = [];

		if (!current.title) {
			missing.push({ id: 'title', message: messages.title });
		}

		if (!current.productName) {
			missing.push({ id: 'productName', message: messages.productName });
		}

		if (!current.price) {
			missing.push({ id: 'price', message: messages.price });
		}

		if (materialsRequiredForSave() && !current.hasMaterials && !(current.materialIds && current.materialIds.length)) {
			missing.push({ id: 'materials', message: messages.materials });
		}

		return missing;
	}

	function getRequiredFieldsMessage(missing) {
		missing = missing || getMissingRequiredFields();

		if (!missing.length) {
			return '';
		}

		if (missing.length === 1) {
			return missing[0].message;
		}

		return (cfg.strings && cfg.strings.requiredFieldsSummary) || 'Заполните обязательные поля перед сохранением платёжной кнопки.';
	}

	function shouldBlockPaymentButtonSave() {
		return getMissingRequiredFields().length > 0;
	}

	function showEditorErrorNotice(message) {
		var noticesDispatch = window.wp && wp.data && wp.data.dispatch ? wp.data.dispatch('core/notices') : null;

		if (noticesDispatch && noticesDispatch.createErrorNotice) {
			noticesDispatch.createErrorNotice(message, {
				id: REQUIRED_NOTICE_ID,
				type: 'snackbar',
			});
			return;
		}

		window.alert(message);
	}

	function ensureTitleRequiredNotice() {
		var $titleWrap = $('.edit-post-visual-editor__post-title-wrapper, .editor-post-title').first();

		if (!$titleWrap.length) {
			return $();
		}

		var $notice = $('#art_lms_title_required_notice');

		if (!$notice.length) {
			$notice = $('<p>', {
				id: 'art_lms_title_required_notice',
				class: 'art-lms-field-required-notice art-lms-title-required-notice',
				role: 'alert',
				text: getRequiredFieldMessages().title,
			});
			$titleWrap.after($notice);
		}

		return $notice;
	}

	function toggleFieldRequiredNotice($notice, isRequired) {
		if (!$notice || !$notice.length) {
			return;
		}

		$notice.each(function () {
			var $el = $(this);

			if (isRequired) {
				$el.prop('hidden', false);
				$el.removeAttr('hidden');
				$el.removeClass('is-required-notice-hidden');
				$el.addClass('is-required-notice-visible');
				$el.css('display', '');
				return;
			}

			$el.prop('hidden', true);
			$el.attr('hidden', 'hidden');
			$el.removeClass('is-required-notice-visible');
			$el.addClass('is-required-notice-hidden');
			$el.css('display', 'none');
		});
	}

	function toggleFieldRequiredState($fieldWrap, isRequired) {
		if (!$fieldWrap || !$fieldWrap.length) {
			return;
		}

		$fieldWrap.toggleClass('is-field-required', !!isRequired);
	}

	function shouldShowRequiredNotice(isMissing) {
		return validationAttempted && !!isMissing;
	}

	function updateRequiredFieldsUi() {
		var state = getRequiredFieldState();
		var missing = getMissingRequiredFields(state);
		var missingMap = {};

		missing.forEach(function (item) {
			missingMap[item.id] = true;
		});

		var $titleWrap = $('.edit-post-visual-editor__post-title-wrapper, .editor-post-title, .editor-visual-editor__post-title-wrapper').first();
		var $titleInput = $('.editor-post-title__input, #title, #post-title-0').first();
		var $titleNotice = ensureTitleRequiredNotice();

		toggleFieldRequiredNotice($titleNotice, shouldShowRequiredNotice(missingMap.title));
		toggleFieldRequiredState($titleWrap.length ? $titleWrap : $titleInput, shouldShowRequiredNotice(missingMap.title));
		toggleFieldRequiredState($titleInput, shouldShowRequiredNotice(missingMap.title));

		// Also update title highlight inside the editor canvas iframe when present.
		$('iframe').each(function () {
			try {
				if (!this.contentDocument) {
					return;
				}

				var $iframeTitle = $(this.contentDocument).find(
					'.edit-post-visual-editor__post-title-wrapper, .editor-post-title, .editor-post-title__input'
				);

				toggleFieldRequiredState($iframeTitle, shouldShowRequiredNotice(missingMap.title));
			} catch (error) {
				// Ignore cross-origin frames.
			}
		});

		// Update notices globally by class (avoid #id lookups with duplicate IDs).
		toggleFieldRequiredNotice(
			$('.art-lms-product-name-required-notice'),
			shouldShowRequiredNotice(missingMap.productName)
		);
		toggleFieldRequiredState(
			$('input[name="art_lms_product_name"]').closest('td'),
			shouldShowRequiredNotice(missingMap.productName)
		);

		toggleFieldRequiredNotice($('.art-lms-price-required-notice'), shouldShowRequiredNotice(missingMap.price));
		toggleFieldRequiredState($('input[name="art_lms_price"]').closest('td'), shouldShowRequiredNotice(missingMap.price));

		toggleFieldRequiredNotice(
			$('.art-lms-materials-required-notice, .art-lms-material-picker__required-notice'),
			shouldShowRequiredNotice(missingMap.materials)
		);
		$('.art-lms-material-picker').toggleClass('is-materials-required', shouldShowRequiredNotice(missingMap.materials));
	}

	function scrollToFirstMissingField(missing) {
		missing = missing || getMissingRequiredFields();

		if (!missing.length) {
			return;
		}

		var target = null;
		var firstId = missing[0].id;
		var $root = getVisibleMetaBox();

		if (firstId === 'title') {
			target = $('.editor-post-title__input, #title').first()[0];
		} else if (firstId === 'productName') {
			target = $('input[name="art_lms_product_name"]:visible').first()[0] || $root.find('input[name="art_lms_product_name"]')[0];
		} else if (firstId === 'price') {
			target = $('input[name="art_lms_price"]:visible').first()[0] || $root.find('input[name="art_lms_price"]')[0];
		} else if (firstId === 'materials') {
			target = $root.find('.art-lms-materials-required-notice:visible, .art-lms-material-picker').first()[0];
		}

		if (target && target.scrollIntoView) {
			target.scrollIntoView({ behavior: 'smooth', block: 'center' });
		}
	}

	function showRequiredFieldsFeedback() {
		validationAttempted = true;
		var missing = getMissingRequiredFields();

		updateRequiredFieldsUi();
		showEditorErrorNotice(getRequiredFieldsMessage(missing));
		scrollToFirstMissingField(missing);
	}

	function bindRequiredFieldsLiveUpdates() {
		$(document)
			.off(
				'input.artLmsRequiredLive change.artLmsRequiredLive',
				'.art-lms-payment-button-meta-box input, .art-lms-payment-button-meta-box select, .editor-post-title__input, #title, #post-title-0'
			)
			.on(
				'input.artLmsRequiredLive change.artLmsRequiredLive',
				'.art-lms-payment-button-meta-box input, .art-lms-payment-button-meta-box select, .editor-post-title__input, #title, #post-title-0',
				function () {
					var $field = $(this);

					if ($field.closest('.art-lms-payment-button-meta-box').length) {
						syncMetaFieldAcrossBoxes($field);
					}

					window.setTimeout(updateRequiredFieldsUi, 0);
				}
			);

		$(document)
			.off('click.artLmsMaterialLive', '.art-lms-material-picker__add, .art-lms-material-picker__remove')
			.on('click.artLmsMaterialLive', '.art-lms-material-picker__add, .art-lms-material-picker__remove', function () {
				window.setTimeout(updateRequiredFieldsUi, 0);
			});
	}

	function watchMetaBoxMount() {
		if (!window.MutationObserver) {
			return;
		}

		var observer = new MutationObserver(function () {
			if (!$('.art-lms-payment-button-meta-box').length) {
				return;
			}

			updateRequiredFieldsUi();

			if (!paymentButtonEditorInitialized) {
				initPaymentButtonEditor();
			}
		});

		observer.observe(document.body, {
			childList: true,
			subtree: true,
		});
	}

	function bindRequiredFieldsValidation() {
		updateRequiredFieldsUi();

		if (window.wp && wp.data && wp.data.subscribe) {
			var lastTitle = null;
			var lastMaterials = null;
			var lastProduct = null;
			var lastPrice = null;

			wp.data.subscribe(function () {
				var title = getEditedTitle();
				var materialsKey = getSelectedMaterialIds().join(',');
				var product = getNamedFieldValue('art_lms_product_name');
				var price = getNamedFieldValue('art_lms_price');

				if (
					title === lastTitle &&
					materialsKey === lastMaterials &&
					product === lastProduct &&
					price === lastPrice
				) {
					return;
				}

				lastTitle = title;
				lastMaterials = materialsKey;
				lastProduct = product;
				lastPrice = price;
				updateRequiredFieldsUi();
			});
		}
	}

	function bindPreSavePostFilter() {
		if (!window.wp || !wp.hooks) {
			return;
		}

		wp.hooks.addFilter('editor.preSavePost', 'art-lms/required-fields', function (edits, options) {
			if (options && options.isAutosave) {
				return edits;
			}

			var missing = getMissingRequiredFields();

			if (!missing.length) {
				return edits;
			}

			showRequiredFieldsFeedback();
			throw new Error(getRequiredFieldsMessage(missing));
		});
	}

	function refreshMaterialSelectOptions($box) {
		var $roots = $box && $box.length ? $box : getAllMetaBoxes();
		var catalog = getMaterialCatalog();
		var selectedIds = getSelectedMaterialIds();

		$roots.each(function () {
			var $select = $(this).find('.art-lms-material-picker__select');
			var currentValue = $select.val();

			$select.find('option:not(:first)').remove();

			Object.keys(catalog).forEach(function (key) {
				var id = parseInt(key, 10) || 0;

				if (!id || selectedIds.indexOf(id) !== -1) {
					return;
				}

				$select.append(
					$('<option>', {
						value: String(id),
						text: catalog[key],
					})
				);
			});

			if (currentValue && selectedIds.indexOf(parseInt(currentValue, 10)) === -1) {
				$select.val(currentValue);
			} else {
				$select.val('');
			}
		});
	}

	function renderSelectedEmptyState($picker) {
		var $pickers = $picker && $picker.length ? $picker : $('.art-lms-material-picker');

		$pickers.each(function () {
			var $currentPicker = $(this);
			var $list = $currentPicker.find('.art-lms-material-picker__selected');
			var emptyLabel = $currentPicker.data('emptyLabel') || '';
			var $empty = $list.find('.art-lms-material-picker__empty');

			if ($list.find('.art-lms-material-picker__item').length) {
				$empty.remove();
				return;
			}

			if (!$empty.length && emptyLabel) {
				$list.append(
					$('<li>', {
						class: 'art-lms-material-picker__empty',
						text: emptyLabel,
					})
				);
			}
		});
	}

	function addMaterial(materialId, $box) {
		var catalog = getMaterialCatalog();
		var id = parseInt(materialId, 10) || 0;

		if (!id || !(catalog[id] || catalog[String(id)])) {
			return;
		}

		var label = catalog[id] || catalog[String(id)];

		// Already selected anywhere in the editor.
		if (getSelectedMaterialIds().indexOf(id) !== -1) {
			updateRequiredFieldsUi();
			return;
		}

		getAllMetaBoxes().each(function () {
			var $root = $(this);
			var $list = $root.find('.art-lms-material-picker__selected');

			if (!$list.length || $list.find('[data-material-id="' + id + '"]').length) {
				return;
			}

			$list.find('.art-lms-material-picker__empty').remove();

			$list.append(
				$('<li class="art-lms-material-picker__item"></li>')
					.attr('data-material-id', String(id))
					.append($('<span>', { class: 'art-lms-material-picker__title', text: label }))
					.append(buildMaterialAccessControls(id, resolveAccessDays()))
					.append(
						$('<button>', {
							type: 'button',
							class: 'button-link-delete art-lms-material-picker__remove',
							text: cfg.strings && cfg.strings.remove ? cfg.strings.remove : 'Remove',
						})
					)
					.append(
						$('<input>', {
							type: 'hidden',
							name: 'art_lms_material_ids[]',
							value: String(id),
						})
					)
			);
		});

		refreshMaterialSelectOptions();
		renderSelectedEmptyState();
		markUserChanged();
		pushMetaToEditor();
		updateRequiredFieldsUi();
	}

	function removeMaterial($item) {
		var id = parseInt($item.attr('data-material-id') || $item.data('material-id') || 0, 10) || 0;

		if (id) {
			$('.art-lms-material-picker__item[data-material-id="' + id + '"]').remove();
		} else {
			$item.remove();
		}

		refreshMaterialSelectOptions();
		renderSelectedEmptyState();
		markUserChanged();
		pushMetaToEditor();
		updateRequiredFieldsUi();
	}

	function collectMeta() {
		var meta = {};

		if (metaKeys.productName) {
			meta[metaKeys.productName] = getNamedFieldValue('art_lms_product_name');
		}

		if (metaKeys.comparePrice) {
			meta[metaKeys.comparePrice] = getNamedFieldValue('art_lms_compare_price');
		}

		if (metaKeys.price) {
			meta[metaKeys.price] = getNamedFieldValue('art_lms_price');
		}

		if (metaKeys.accessDays) {
			meta[metaKeys.accessDays] =
				getAccessScope() === 'per_material'
					? getSharedAccessDaysSeed()
					: resolveAccessDaysFromMode(
							getNamedFieldValue('art_lms_access_mode'),
							getNamedFieldValue('art_lms_access_days_custom')
					  );
		}

		if (metaKeys.accessScope) {
			meta[metaKeys.accessScope] = getAccessScope();
		}

		if (metaKeys.materialAccessDays) {
			meta[metaKeys.materialAccessDays] = getMaterialAccessDaysMap();
		}

		if (metaKeys.materialIds) {
			meta[metaKeys.materialIds] = getSelectedMaterialIds();
		}

		if (metaKeys.enabled) {
			meta[metaKeys.enabled] = getButtonEnabledState() === '1';
		}

		return meta;
	}

	function pushMetaToEditor() {
		if (!window.wp || !wp.data || !wp.data.select('core/editor')) {
			return;
		}

		var editor = wp.data.select('core/editor');
		var currentMeta = editor.getEditedPostAttribute('meta') || {};

		wp.data.dispatch('core/editor').editPost({
			meta: $.extend({}, currentMeta, collectMeta()),
		});
	}

	function bindEditorSync() {
		if (!window.wp || !wp.data || !wp.data.subscribe) {
			return;
		}

		var wasSaving = false;

		wp.data.subscribe(function () {
			var editor = wp.data.select('core/editor');

			if (!editor || !editor.isSavingPost) {
				return;
			}

			var isSaving = editor.isSavingPost();

			if (isSaving && !wasSaving) {
				pushMetaToEditor();
			}

			wasSaving = isSaving;
		});
	}

	function bindMaterialPicker() {
		getAllMetaBoxes().each(function () {
			renderSelectedEmptyState($(this).find('.art-lms-material-picker'));
		});

		$(document)
			.off('click.artLmsMaterialAdd', '.art-lms-material-picker__add')
			.on('click.artLmsMaterialAdd', '.art-lms-material-picker__add', function (event) {
				event.preventDefault();

				var $box = $(this).closest('.art-lms-payment-button-meta-box');
				var materialId = $box.find('.art-lms-material-picker__select').val();

				addMaterial(materialId, $box);
			});

		$(document)
			.off('click.artLmsMaterialRemove', '.art-lms-material-picker__remove')
			.on('click.artLmsMaterialRemove', '.art-lms-material-picker__remove', function (event) {
				event.preventDefault();
				removeMaterial($(this).closest('.art-lms-material-picker__item'));
			});
	}

	function bindUserChangeTracking() {
		$(document).on(
			'input.artLmsPaymentButtonChange change.artLmsPaymentButtonChange',
			'.editor-post-title__input, #title, .art-lms-payment-button-meta-box input, .art-lms-payment-button-meta-box select, .art-lms-payment-button-status input',
			function () {
				if (!paymentButtonEditorInitialized) {
					return;
				}

				markUserChanged();
			}
		);
	}

	function waitForStableBaseline(attempts) {
		attempts = attempts || 0;

		if (!paymentButtonEditorInitialized) {
			return;
		}

		var initialTitle = '';

		try {
			initialTitle = JSON.parse(getInitialStateRaw() || '{}').title || '';
		} catch (error) {
			initialTitle = '';
		}

		if (
			window.wp &&
			wp.data &&
			wp.data.select('core/editor') &&
			initialTitle &&
			!getEditedTitle()
		) {
			if (attempts < 50) {
				window.setTimeout(function () {
					waitForStableBaseline(attempts + 1);
				}, 100);
				return;
			}
		}

		captureStableBaseline();
	}

	function getCopyText($button) {
		var directValue = $button.attr('data-copy-value');

		if (directValue) {
			return $.trim(directValue);
		}

		var targetSelector = $button.attr('data-copy-target');
		var $target = targetSelector ? $(targetSelector).first() : $();
		var mode = $button.attr('data-copy-mode');

		if (!$target.length) {
			return '';
		}

		if (mode === 'text' || $target.is('a')) {
			return $.trim($target.attr('href') || $target.text() || '');
		}

		return $.trim($target.text() || '');
	}

	function fallbackCopy(text, deferred) {
		var textarea = document.createElement('textarea');

		textarea.value = text;
		textarea.setAttribute('readonly', '');
		textarea.style.position = 'fixed';
		textarea.style.top = '0';
		textarea.style.left = '-9999px';
		// Below 16px iOS zooms the page while the helper is focused.
		textarea.style.fontSize = '16px';

		document.body.appendChild(textarea);
		textarea.focus();
		textarea.select();
		textarea.setSelectionRange(0, text.length);

		try {
			if (document.execCommand('copy')) {
				deferred.resolve();
			} else {
				deferred.reject();
			}
		} catch (error) {
			deferred.reject(error);
		}

		document.body.removeChild(textarea);
	}

	function copyToClipboard(text) {
		var deferred = $.Deferred();

		if (!text) {
			return deferred.reject().promise();
		}

		if (navigator.clipboard && window.isSecureContext) {
			navigator.clipboard.writeText(text).then(function () {
				deferred.resolve();
			}).catch(function () {
				fallbackCopy(text, deferred);
			});

			return deferred.promise();
		}

		fallbackCopy(text, deferred);
		return deferred.promise();
	}

	function selectElementText(element) {
		if (!element) {
			return;
		}

		var range = document.createRange();
		var selection = window.getSelection();

		range.selectNodeContents(element);
		selection.removeAllRanges();
		selection.addRange(range);
	}

	function bindShortcodeAutoSelect() {
		$(document)
			.off('click.artLmsShortcodeSelect focus.artLmsShortcodeSelect', '.art-lms-shortcode-select')
			.on('click.artLmsShortcodeSelect focus.artLmsShortcodeSelect', '.art-lms-shortcode-select', function () {
				selectElementText(this);
			});
	}

	function announceCopy($button, message) {
		var $region = $button.siblings('.art-lms-copy-status');

		if (!$region.length) {
			$region = $('<span class="art-lms-copy-status screen-reader-text" aria-live="polite"></span>');
			$button.after($region);
		}

		$region.text(message || '');
	}

	function bindCopyButtons() {
		$(document).off('click.artLmsCopy', '.art-lms-copy-button');
		$(document).on('click.artLmsCopy', '.art-lms-copy-button', function (event) {
			event.preventDefault();

			var $button = $(this);
			var text = getCopyText($button);
			var defaultTitle = $button.attr('data-default-title') || $button.attr('title') || '';
			var copiedText = (cfg.strings && cfg.strings.copied) || 'Copied!';
			var failedText = (cfg.strings && cfg.strings.copyFailed) || 'Copy failed';

			$button.attr('data-default-title', defaultTitle);
			window.clearTimeout($button.data('artLmsCopyTimer'));

			function scheduleReset() {
				$button.data('artLmsCopyTimer', window.setTimeout(function () {
					$button.removeClass('is-copied is-copy-failed');
					$button.attr('title', defaultTitle);
					announceCopy($button, '');
				}, 2000));
			}

			if (!text) {
				$button.addClass('is-copy-failed').attr('title', failedText);
				announceCopy($button, failedText);
				scheduleReset();
				return;
			}

			copyToClipboard(text)
				.done(function () {
					$button.removeClass('is-copy-failed').addClass('is-copied');
					$button.attr('title', copiedText);
					announceCopy($button, copiedText);
					scheduleReset();
				})
				.fail(function () {
					// iOS over plain http refuses clipboard access: select the text for a manual copy.
					var $target = $($button.attr('data-copy-target') || '');

					if ($target.length) {
						selectElementText($target[0]);
					}

					$button.removeClass('is-copied').addClass('is-copy-failed');
					$button.attr('title', failedText);
					announceCopy($button, failedText);
					scheduleReset();
				});
		});
	}

	function initPaymentButtonEditor() {
		if (paymentButtonEditorInitialized) {
			return true;
		}

		if (!$('.art-lms-payment-button-meta-box').length) {
			return false;
		}

		paymentButtonEditorInitialized = true;
		getSavedState();
		toggleAccessCustomField();
		toggleAccessScopeUi();
		bindMaterialPicker();
		bindRequiredFieldsValidation();
		bindPreSavePostFilter();
		bindSaveButtons();
		bindUnsavedGuards();
		bindSaveStateReset();
		bindUserChangeTracking();
		$(document)
			.off('blur.artLmsNumInput', '.art-lms-num-input')
			.on('blur.artLmsNumInput', '.art-lms-num-input', function () {
				formatNumInput($(this));
				syncMetaFieldAcrossBoxes($(this));
				pushMetaToEditor();
			});
		$('.art-lms-num-input').each(function () {
			formatNumInput($(this));
		});
		$(document)
			.off('change.artLmsAccessMode', '.art-lms-access-mode')
			.on('change.artLmsAccessMode', '.art-lms-access-mode', function () {
				var $field = $(this);
				var $root = $field.closest('.art-lms-payment-button-meta-box');
				var previousScope = $root.attr('data-access-scope') || 'shared';
				var nextMode = String($field.val() || '0');
				var nextScope = nextMode === 'per_material' ? 'per_material' : 'shared';
				var customDays = getNamedFieldValue('art_lms_access_days_custom');

				syncMetaFieldAcrossBoxes($field);

				if (previousScope !== 'per_material' && nextScope === 'per_material') {
					seedMaterialAccessFromShared();
				}

				toggleAccessScopeUi();

				if (nextScope !== 'per_material') {
					getAllMetaBoxes().attr(
						'data-shared-access-days',
						String(resolveAccessDaysFromMode(nextMode, customDays))
					);
				}

				pushMetaToEditor();
				updateRequiredFieldsUi();
			});
		$(document)
			.off('input.artLmsAccessDaysCustom change.artLmsAccessDaysCustom', '[name="art_lms_access_days_custom"]')
			.on('input.artLmsAccessDaysCustom change.artLmsAccessDaysCustom', '[name="art_lms_access_days_custom"]', function () {
				if (getAccessScope() === 'per_material') {
					return;
				}

				rememberSharedAccessDays();
			});
		$(document)
			.off('change.artLmsMaterialAccessMode', '.art-lms-material-access-mode')
			.on('change.artLmsMaterialAccessMode', '.art-lms-material-access-mode', function () {
				var $select = $(this);
				var name = $select.attr('name');
				var val = $select.val();

				toggleMaterialAccessCustomField($select);

				if (name) {
					$('[name="' + name + '"]')
						.not($select)
						.each(function () {
							var $other = $(this);

							if ($other.val() !== val) {
								$other.val(val);
							}

							toggleMaterialAccessCustomField($other);
						});
				}

				pushMetaToEditor();
				updateRequiredFieldsUi();
			});
		$(document)
			.off('input.artLmsMetaBox change.artLmsMetaBox', '.art-lms-payment-button-meta-box input, .art-lms-payment-button-meta-box select')
			.on('input.artLmsMetaBox change.artLmsMetaBox', '.art-lms-payment-button-meta-box input, .art-lms-payment-button-meta-box select', function () {
				syncMetaFieldAcrossBoxes($(this));
				pushMetaToEditor();
				updateRequiredFieldsUi();
			});
		$(document).on(
			'input.artLmsRequiredFields change.artLmsRequiredFields',
			'.editor-post-title__input, #title, input[name="art_lms_product_name"], input[name="art_lms_price"]',
			function () {
				var $field = $(this);

				if ($field.is('input[name="art_lms_product_name"], input[name="art_lms_price"]')) {
					syncMetaFieldAcrossBoxes($field);
				}

				updateRequiredFieldsUi();
			}
		);
		$(document).on('change.artLmsButtonStatus', '.art-lms-payment-button-status input', pushMetaToEditor);
		bindEditorSync();
		pushMetaToEditor();
		waitForStableBaseline(0);

		return true;
	}

	function waitForPaymentButtonEditor(attempts) {
		attempts = attempts || 0;

		if (initPaymentButtonEditor()) {
			return;
		}

		if (attempts < 600) {
			window.setTimeout(function () {
				waitForPaymentButtonEditor(attempts + 1);
			}, 100);
		}
	}

	$(document).ready(function () {
		bindCopyButtons();
		bindShortcodeAutoSelect();
		bindRequiredFieldsLiveUpdates();
		watchMetaBoxMount();
		updateRequiredFieldsUi();
		waitForPaymentButtonEditor(0);
	});
})(jQuery);
