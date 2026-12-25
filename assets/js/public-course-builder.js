(function () {
	'use strict';

	function setExpanded(button, expanded) {
		var block = button.closest('.art-lms-course__block');
		var body = block ? block.querySelector('.art-lms-course__block-body') : null;

		button.setAttribute('aria-expanded', expanded ? 'true' : 'false');

		if (block) {
			block.classList.toggle('is-open', expanded);
		}

		if (body) {
			body.hidden = !expanded;
		}

		syncContentsToggle(button.closest('.art-lms-course__toc'));
	}

	function contentsButtons(toc) {
		return toc ? toc.querySelectorAll('[data-art-lms-block-toggle]') : [];
	}

	function anyContentsExpanded(toc) {
		var buttons = contentsButtons(toc);
		var i;

		for (i = 0; i < buttons.length; i += 1) {
			if (buttons[i].getAttribute('aria-expanded') === 'true') {
				return true;
			}
		}

		return false;
	}

	function syncContentsToggle(toc) {
		var toggle = toc ? toc.querySelector('[data-art-lms-contents-toggle]') : null;
		var expanded;

		if (!toggle) {
			return;
		}

		expanded = anyContentsExpanded(toc);
		toggle.setAttribute('aria-expanded', expanded ? 'true' : 'false');
		toggle.textContent = expanded
			? (toggle.getAttribute('data-collapse-label') || 'Свернуть')
			: (toggle.getAttribute('data-expand-label') || 'Развернуть');
	}

	function toggleAllContents(button) {
		var toc = button.closest('.art-lms-course__toc');
		var expand = !anyContentsExpanded(toc);

		contentsButtons(toc).forEach(function (blockToggle) {
			setExpanded(blockToggle, expand);
		});
	}

	function hideLockTips(except) {
		document.querySelectorAll('[data-art-lms-lock-tip]').forEach(function (button) {
			var tip = button.querySelector('.art-lms-course__lock-tip');

			if (button !== except && tip) {
				tip.hidden = true;
			}
		});
	}

	function toggleLockTip(button) {
		var tip = button.querySelector('.art-lms-course__lock-tip');

		if (!tip) {
			return;
		}

		var open = tip.hidden;
		hideLockTips(button);
		tip.hidden = !open;
	}

	document.addEventListener('click', function (event) {
		var contentsToggle = event.target.closest('[data-art-lms-contents-toggle]');
		var toggle = event.target.closest('[data-art-lms-block-toggle]');
		var lock = event.target.closest('[data-art-lms-lock-tip]');

		if (contentsToggle) {
			event.preventDefault();
			toggleAllContents(contentsToggle);
			return;
		}

		if (toggle) {
			event.preventDefault();
			setExpanded(toggle, toggle.getAttribute('aria-expanded') !== 'true');
			return;
		}

		if (lock) {
			event.preventDefault();
			event.stopPropagation();
			toggleLockTip(lock);
			return;
		}

		hideLockTips();
	});

	document.addEventListener('mouseover', function (event) {
		var lock = event.target.closest('[data-art-lms-lock-tip]');

		if (!lock || window.matchMedia('(hover: none)').matches) {
			return;
		}

		hideLockTips(lock);
		var tip = lock.querySelector('.art-lms-course__lock-tip');

		if (tip) {
			tip.hidden = false;
		}
	});

	document.addEventListener('mouseout', function (event) {
		var lock = event.target.closest('[data-art-lms-lock-tip]');

		if (!lock || window.matchMedia('(hover: none)').matches) {
			return;
		}

		if (lock.contains(event.relatedTarget)) {
			return;
		}

		var tip = lock.querySelector('.art-lms-course__lock-tip');

		if (tip) {
			tip.hidden = true;
		}
	});
})();
