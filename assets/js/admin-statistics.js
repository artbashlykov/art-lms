(function ($) {
	'use strict';

	function bindDateClearButton($input) {
		var $widget = $input.datepicker('widget');
		var $pane = $widget.find('.ui-datepicker-buttonpane');

		if (!$pane.length) {
			return;
		}

		$pane.find('.art-lms-datepicker-clear').remove();

		$('<button type="button" class="ui-datepicker-current ui-state-default ui-priority-secondary ui-corner-all art-lms-datepicker-clear"></button>')
			.text(artLmsAdminStatistics.strings.clearDate)
			.on('click', function (event) {
				event.preventDefault();
				$input.val('').trigger('change');
				$input.datepicker('hide');
			})
			.prependTo($pane);
	}

	/**
	 * Touch devices get the native date picker: the jQuery UI one opens under the keyboard.
	 */
	function useNativeDateInputs($scope) {
		if (!window.matchMedia || !window.matchMedia('(pointer: coarse)').matches) {
			return false;
		}

		$scope.find('.art-lms-date-input').each(function () {
			try {
				this.type = 'date';
			} catch (error) {
				return;
			}

			this.removeAttribute('placeholder');
			$(this).addClass('is-native-date');
		});

		return true;
	}

	function initDatepickers($scope) {
		if (useNativeDateInputs($scope)) {
			return;
		}

		if (!$.datepicker || !artLmsAdminStatistics.datepicker) {
			return;
		}

		$.datepicker.regional.ru = $.extend(
			{
				dateFormat: 'yy-mm-dd',
				firstDay: 1,
				isRTL: false,
				showMonthAfterYear: false,
				yearSuffix: '',
			},
			artLmsAdminStatistics.datepicker
		);

		$.datepicker.setDefaults($.datepicker.regional.ru);

		$scope.find('.art-lms-date-input').each(function () {
			var $input = $(this);

			if ($input.hasClass('has-art-lms-datepicker')) {
				return;
			}

			$input.addClass('has-art-lms-datepicker');

			$input.datepicker({
				dateFormat: 'yy-mm-dd',
				showButtonPanel: true,
				beforeShow: function () {
					window.setTimeout(function () {
						bindDateClearButton($input);
					}, 0);
				},
				onChangeMonthYear: function () {
					window.setTimeout(function () {
						bindDateClearButton($input);
					}, 0);
				},
			});
		});
	}

	/**
	 * Newest days are on the right — start scrolled there; tap a bar to pin its amount.
	 */
	function initChart($scope) {
		$scope.find('.art-lms-statistics-chart').each(function () {
			var chart = this;

			if (chart.scrollWidth > chart.clientWidth) {
				chart.scrollLeft = chart.scrollWidth;
			}
		});

		$scope.on('click', '.art-lms-statistics-chart__bar-wrap', function () {
			var $wrap = $(this);
			var wasActive = $wrap.hasClass('is-active');

			$scope.find('.art-lms-statistics-chart__bar-wrap.is-active').removeClass('is-active');

			if (!wasActive) {
				$wrap.addClass('is-active');
			}
		});
	}

	$(function () {
		var $page = $('.art-lms-statistics-page');

		if (!$page.length || typeof artLmsAdminStatistics === 'undefined') {
			return;
		}

		initDatepickers($page);
		initChart($page);
	});
})(jQuery);
