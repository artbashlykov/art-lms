( function () {
	'use strict';

	var config = window.artLmsCourseBuilder || {};
	var i18n = config.i18n || {};
	var busy = false;
	var renaming = false;
	var dragState = null;
	var dragBound = false;

	function getBuilder() {
		return document.getElementById( 'art-lms-course-builder' );
	}

	function getBody() {
		return document.getElementById( 'art-lms-course-builder-body' );
	}

	function getMaterialId() {
		if ( config.materialId ) {
			return parseInt( config.materialId, 10 ) || 0;
		}

		if ( window.wp && wp.data && wp.data.select( 'core/editor' ) ) {
			return parseInt( wp.data.select( 'core/editor' ).getCurrentPostId(), 10 ) || 0;
		}

		return 0;
	}

	function currentTab() {
		var tabs = document.getElementById( 'art-lms-material-tabs' );

		if ( tabs ) {
			return tabs.getAttribute( 'data-tab' ) || 'page';
		}

		if ( document.body.classList.contains( 'art-lms-material-tab-builder' ) ) {
			return 'builder';
		}

		return 'page';
	}

	function request( path, options ) {
		var opts = options || {};

		return window.fetch( config.restUrl + path, {
			method: opts.method || 'GET',
			credentials: 'same-origin',
			headers: {
				'Content-Type': 'application/json',
				'X-WP-Nonce': config.nonce
			},
			body: opts.body ? JSON.stringify( opts.body ) : undefined
		} ).then( function ( response ) {
			return response.json().then( function ( data ) {
				if ( ! response.ok ) {
					throw new Error( ( data && data.message ) || i18n.saveError );
				}

				return data;
			} );
		} );
	}

	function setBusy( state ) {
		busy = !! state;
		var builder = getBuilder();

		if ( builder ) {
			builder.classList.toggle( 'is-busy', busy );
		}
	}

	function showMessage( text ) {
		var body = getBody();

		if ( ! body ) {
			return;
		}

		body.textContent = '';
		var message = document.createElement( 'p' );
		message.className = 'art-lms-course-builder__message';
		message.textContent = text;
		body.appendChild( message );
	}

	function createBadge( text, extraClass ) {
		var badge = document.createElement( 'span' );
		badge.className = 'art-lms-course-builder__badge' + ( extraClass ? ' ' + extraClass : '' );
		badge.textContent = text;
		return badge;
	}

	function createIconButton( action, itemId, icon, label, extra ) {
		var button = document.createElement( 'button' );
		var glyph = document.createElement( 'span' );

		button.type = 'button';
		button.className = 'art-lms-course-builder__icon-btn';
		button.setAttribute( 'data-action', action );
		button.setAttribute( 'data-id', String( itemId ) );
		button.setAttribute( 'aria-label', label );
		button.title = label;

		if ( extra ) {
			Object.keys( extra ).forEach( function ( key ) {
				button.setAttribute( key, extra[ key ] );
			} );
		}

		glyph.className = 'dashicons ' + icon;
		glyph.setAttribute( 'aria-hidden', 'true' );
		button.appendChild( glyph );

		return button;
	}

	function createMoveButtons( item, isFirst, isLast ) {
		var wrap = document.createElement( 'div' );
		var up = createIconButton( 'move', item.id, 'dashicons-arrow-up-alt2', i18n.up, {
			'data-direction': 'up'
		} );
		var down = createIconButton( 'move', item.id, 'dashicons-arrow-down-alt2', i18n.down, {
			'data-direction': 'down'
		} );

		wrap.className = 'art-lms-course-builder__move';
		up.disabled = !! isFirst;
		down.disabled = !! isLast;
		wrap.appendChild( up );
		wrap.appendChild( down );

		return wrap;
	}

	function createTitleButton( item ) {
		var button = document.createElement( 'button' );
		button.type = 'button';
		button.className = 'art-lms-course-builder__title';
		button.setAttribute( 'data-action', 'rename' );
		button.setAttribute( 'data-id', String( item.id ) );
		button.setAttribute( 'data-title', item.title );
		button.title = i18n.renameItem || '';
		button.textContent = item.title;
		return button;
	}

	function createActions( item ) {
		var actions = document.createElement( 'div' );
		var status = document.createElement( 'button' );
		var edit = document.createElement( 'a' );

		actions.className = 'art-lms-course-builder__actions';

		status.type = 'button';
		status.className = 'art-lms-course-builder__status';
		status.setAttribute( 'data-action', 'status' );
		status.setAttribute( 'data-id', String( item.id ) );
		status.setAttribute( 'data-status', 'publish' === item.status ? 'draft' : 'publish' );
		status.textContent = 'publish' === item.status ? i18n.draft : i18n.publish;

		edit.className = 'art-lms-course-builder__icon-btn';
		edit.href = item.edit_url;
		edit.target = '_blank';
		edit.rel = 'noopener noreferrer';
		edit.setAttribute( 'aria-label', i18n.openItem || i18n.editItem );
		edit.title = i18n.openItem || i18n.editItem;
		edit.innerHTML = '<span class="dashicons dashicons-edit" aria-hidden="true"></span>';

		actions.appendChild( status );

		if ( item.view_url ) {
			var view = document.createElement( 'a' );
			view.className = 'art-lms-course-builder__icon-btn';
			view.href = item.view_url;
			view.target = '_blank';
			view.rel = 'noopener noreferrer';
			view.setAttribute( 'aria-label', i18n.viewItem || '' );
			view.title = i18n.viewItem || '';
			view.innerHTML = '<span class="dashicons dashicons-visibility" aria-hidden="true"></span>';
			actions.appendChild( view );
		}

		actions.appendChild( edit );
		actions.appendChild( createIconButton( 'delete', item.id, 'dashicons-trash', i18n.deleteItem, {
			'data-kind': item.lessons ? 'block' : 'lesson',
			'data-title': item.title
		} ) );

		return actions;
	}

	function createDragHandle() {
		var handle = document.createElement( 'button' );
		var glyph = document.createElement( 'span' );

		handle.type = 'button';
		handle.className = 'art-lms-course-builder__drag';
		handle.setAttribute( 'aria-label', i18n.dragLesson || '' );
		handle.title = i18n.dragLesson || '';
		glyph.className = 'dashicons dashicons-menu';
		glyph.setAttribute( 'aria-hidden', 'true' );
		handle.appendChild( glyph );

		return handle;
	}

	function clearDropMarks( builder ) {
		var root = builder || getBuilder();

		if ( ! root ) {
			return;
		}

		root.querySelectorAll( '.is-drop-before, .is-drop-after, .is-drop-target, .is-drop-empty' ).forEach( function ( node ) {
			node.classList.remove( 'is-drop-before', 'is-drop-after', 'is-drop-target', 'is-drop-empty' );
		} );
	}

	function openBlockForDrop( block ) {
		var toggle;

		if ( ! block || block.classList.contains( 'is-open' ) ) {
			return;
		}

		block.classList.add( 'is-open' );
		toggle = block.querySelector( '[data-action="toggle-block"]' );

		if ( toggle ) {
			toggle.setAttribute( 'aria-expanded', 'true' );
		}

		setCollapsed( block.getAttribute( 'data-block-id' ), false );
		syncToolbarToggle();
	}

	function lessonDropIndex( list, clientY, lessonId ) {
		var lessons = Array.prototype.filter.call( list.children, function ( node ) {
			return node.classList.contains( 'art-lms-course-builder__lesson' ) && node.getAttribute( 'data-lesson-id' ) !== String( lessonId );
		} );
		var index = lessons.length;
		var i;
		var rect;

		for ( i = 0; i < lessons.length; i += 1 ) {
			rect = lessons[ i ].getBoundingClientRect();

			if ( clientY < rect.top + ( rect.height / 2 ) ) {
				index = i;
				break;
			}
		}

		return {
			index: index,
			lessons: lessons
		};
	}

	function resolveLessonDrop( clientX, clientY, lessonId ) {
		var node = document.elementFromPoint( clientX, clientY );
		var block;
		var list;
		var drop;

		if ( ! node ) {
			return null;
		}

		block = node.closest( '.art-lms-course-builder__block' );

		if ( ! block ) {
			return null;
		}

		openBlockForDrop( block );
		list = block.querySelector( '.art-lms-course-builder__lessons' );

		if ( ! list ) {
			return null;
		}

		drop = lessonDropIndex( list, clientY, lessonId );

		return {
			block: block,
			list: list,
			blockId: block.getAttribute( 'data-block-id' ),
			index: drop.index,
			lessons: drop.lessons
		};
	}

	function markLessonDrop( drop ) {
		var before;
		var after;

		clearDropMarks();

		if ( ! drop ) {
			return;
		}

		drop.block.classList.add( 'is-drop-target' );

		if ( ! drop.lessons.length ) {
			drop.list.classList.add( 'is-drop-empty' );
			return;
		}

		if ( drop.index >= drop.lessons.length ) {
			after = drop.lessons[ drop.lessons.length - 1 ];
			after.classList.add( 'is-drop-after' );
			return;
		}

		before = drop.lessons[ drop.index ];
		before.classList.add( 'is-drop-before' );
	}

	function currentLessonIndex( lesson ) {
		var list = lesson.parentNode;
		var lessons = Array.prototype.filter.call( list.children, function ( node ) {
			return node.classList.contains( 'art-lms-course-builder__lesson' );
		} );

		return lessons.indexOf( lesson );
	}

	function finishLessonDrag( clientX, clientY ) {
		var state = dragState;
		var drop;
		var fromIndex;

		dragState = null;
		document.body.classList.remove( 'art-lms-course-builder-dragging' );

		if ( ! state ) {
			return;
		}

		state.lesson.classList.remove( 'is-dragging' );
		clearDropMarks();

		if ( ! state.active || busy ) {
			return;
		}

		drop = resolveLessonDrop( clientX, clientY, state.id );

		if ( ! drop ) {
			return;
		}

		fromIndex = state.fromIndex;

		if ( String( drop.blockId ) === String( state.fromBlockId ) && drop.index === fromIndex ) {
			return;
		}

		setCollapsed( drop.blockId, false );
		setBusy( true );
		request( 'admin/course/lessons/' + state.id + '/block', {
			method: 'POST',
			body: {
				block_id: parseInt( drop.blockId, 10 ) || 0,
				index: drop.index
			}
		} )
			.then( renderStructure )
			.catch( function () {
				showMessage( i18n.saveError );
			} )
			.then( function () {
				setBusy( false );
			} );
	}

	function bindLessonDrag() {
		if ( dragBound ) {
			return;
		}

		dragBound = true;

		document.addEventListener( 'mousemove', function ( event ) {
			var drop;

			if ( ! dragState ) {
				return;
			}

			if ( ! dragState.active ) {
				if ( Math.abs( event.clientX - dragState.startX ) < 4 && Math.abs( event.clientY - dragState.startY ) < 4 ) {
					return;
				}

				dragState.active = true;
				dragState.lesson.classList.add( 'is-dragging' );
				document.body.classList.add( 'art-lms-course-builder-dragging' );
			}

			event.preventDefault();
			drop = resolveLessonDrop( event.clientX, event.clientY, dragState.id );
			markLessonDrop( drop );
		} );

		document.addEventListener( 'mouseup', function ( event ) {
			if ( ! dragState ) {
				return;
			}

			finishLessonDrag( event.clientX, event.clientY );
		} );

		document.addEventListener( 'keydown', function ( event ) {
			if ( ! dragState || 'Escape' !== event.key ) {
				return;
			}

			dragState.lesson.classList.remove( 'is-dragging' );
			dragState = null;
			document.body.classList.remove( 'art-lms-course-builder-dragging' );
			clearDropMarks();
		} );
	}

	function startRename( button ) {
		var input = document.createElement( 'input' );

		if ( ! button || renaming ) {
			return;
		}

		renaming = true;
		input.type = 'text';
		input.className = 'art-lms-course-builder__title-input';
		input.value = button.getAttribute( 'data-title' ) || button.textContent;
		input.setAttribute( 'data-id', button.getAttribute( 'data-id' ) );
		input.setAttribute( 'data-title', input.value );
		button.replaceWith( input );
		input.focus();
		input.select();
	}

	function cancelRename( input ) {
		var button;

		if ( ! input ) {
			renaming = false;
			return;
		}

		button = createTitleButton( {
			id: input.getAttribute( 'data-id' ),
			title: input.getAttribute( 'data-title' ) || ''
		} );
		input.replaceWith( button );
		renaming = false;
		button.focus();
	}

	function saveRename( input ) {
		var title;
		var current;

		if ( ! input || busy ) {
			return;
		}

		title = input.value.replace( /^\s+|\s+$/g, '' );
		current = input.getAttribute( 'data-title' ) || '';

		if ( ! title || title === current ) {
			cancelRename( input );
			return;
		}

		setBusy( true );
		request( 'admin/course/items/' + input.getAttribute( 'data-id' ) + '/title', {
			method: 'POST',
			body: { title: title }
		} )
			.then( function ( data ) {
				renaming = false;
				renderStructure( data );
			} )
			.catch( function () {
				showMessage( i18n.saveError );
			} )
			.then( function () {
				setBusy( false );
			} );
	}

	function createMeta( item ) {
		var meta = document.createElement( 'div' );
		meta.className = 'art-lms-course-builder__meta';

		if ( 'publish' !== item.status ) {
			meta.appendChild( createBadge( i18n.draftStatus, 'is-draft' ) );
		}

		return meta;
	}

	function renderLesson( lesson, index, total ) {
		var row = document.createElement( 'li' );
		var main = document.createElement( 'div' );

		row.className = 'art-lms-course-builder__lesson';
		row.setAttribute( 'data-lesson-id', String( lesson.id ) );
		main.className = 'art-lms-course-builder__row';
		main.appendChild( createDragHandle() );
		main.appendChild( createMoveButtons( lesson, 0 === index, index === total - 1 ) );
		main.appendChild( createTitleButton( lesson ) );
		main.appendChild( createMeta( lesson ) );
		main.appendChild( createActions( lesson ) );

		var spacer = document.createElement( 'span' );
		spacer.className = 'art-lms-course-builder__toggle-spacer';
		spacer.setAttribute( 'aria-hidden', 'true' );
		main.appendChild( spacer );
		row.appendChild( main );

		return row;
	}

	function collapsedKey( blockId ) {
		return 'artLmsBlockCollapsed:' + String( blockId );
	}

	function isCollapsed( blockId ) {
		try {
			return '1' === window.sessionStorage.getItem( collapsedKey( blockId ) );
		} catch ( error ) {
			return false;
		}
	}

	function setCollapsed( blockId, collapsed ) {
		try {
			if ( collapsed ) {
				window.sessionStorage.setItem( collapsedKey( blockId ), '1' );
			} else {
				window.sessionStorage.removeItem( collapsedKey( blockId ) );
			}
		} catch ( error ) {
			return;
		}
	}

	function pluralWord( count, one, few, many ) {
		var mod10 = count % 10;
		var mod100 = count % 100;

		if ( 1 === mod10 && 11 !== mod100 ) {
			return one;
		}

		if ( mod10 >= 2 && mod10 <= 4 && ( mod100 < 12 || mod100 > 14 ) ) {
			return few;
		}

		return many;
	}

	function countLabel( count, one, few, many ) {
		return String( count ) + ' ' + pluralWord( count, one, few, many );
	}

	function lessonCountLabel( count ) {
		return countLabel( count, i18n.lessonOne, i18n.lessonFew, i18n.lessonMany );
	}

	function structureSummary( data ) {
		var blocks = data.blocks || [];
		var lessons = 0;
		var drafts = 0;

		blocks.forEach( function ( block ) {
			if ( 'publish' !== block.status ) {
				drafts += 1;
			}

			( block.lessons || [] ).forEach( function ( lesson ) {
				lessons += 1;

				if ( 'publish' !== lesson.status ) {
					drafts += 1;
				}
			} );
		} );

		return [
			countLabel( blocks.length, i18n.blockOne, i18n.blockFew, i18n.blockMany ),
			countLabel( lessons, i18n.lessonOne, i18n.lessonFew, i18n.lessonMany ),
			countLabel( drafts, i18n.draftOne, i18n.draftFew, i18n.draftMany )
		].join( ' · ' );
	}

	function anyBlockOpen() {
		var builder = getBuilder();

		return !! ( builder && builder.querySelector( '.art-lms-course-builder__block.is-open' ) );
	}

	function syncToolbarToggle() {
		var builder = getBuilder();
		var button = builder ? builder.querySelector( '[data-action="toggle-all"]' ) : null;
		var expanded;

		if ( ! button ) {
			return;
		}

		expanded = anyBlockOpen();
		button.setAttribute( 'aria-expanded', expanded ? 'true' : 'false' );
		button.textContent = expanded ? i18n.collapseAll : i18n.expandAll;
	}

	function createToolbar( data ) {
		var toolbar = document.createElement( 'div' );
		var summary = document.createElement( 'p' );
		var actions = document.createElement( 'div' );
		var toggleAll = document.createElement( 'button' );

		toolbar.className = 'art-lms-course-builder__toolbar';
		summary.className = 'art-lms-course-builder__summary';
		summary.textContent = structureSummary( data );
		actions.className = 'art-lms-course-builder__toolbar-actions';

		if ( data.blocks && data.blocks.length ) {
			toggleAll.type = 'button';
			toggleAll.className = 'art-lms-course-builder__toolbar-btn';
			toggleAll.setAttribute( 'data-action', 'toggle-all' );
			toggleAll.textContent = i18n.expandAll;
			actions.appendChild( toggleAll );
		}

		toolbar.appendChild( summary );
		toolbar.appendChild( actions );

		return toolbar;
	}

	function setAllBlocksOpen( open ) {
		var builder = getBuilder();

		if ( ! builder ) {
			return;
		}

		builder.querySelectorAll( '.art-lms-course-builder__block' ).forEach( function ( card ) {
			var blockId = card.getAttribute( 'data-block-id' );
			var toggle = card.querySelector( '[data-action="toggle-block"]' );

			card.classList.toggle( 'is-open', open );

			if ( toggle ) {
				toggle.setAttribute( 'aria-expanded', open ? 'true' : 'false' );
			}

			setCollapsed( blockId, ! open );
		} );

		syncToolbarToggle();
	}

	function createComposer( options ) {
		var wrap = document.createElement( 'div' );
		wrap.className = 'art-lms-course-builder__composer' + ( options.block ? ' art-lms-course-builder__composer--block' : '' );

		var trigger = document.createElement( 'button' );
		trigger.type = 'button';
		trigger.className = 'art-lms-course-builder__add-link';
		trigger.setAttribute( 'data-action', 'show-add' );
		trigger.textContent = '+ ' + options.triggerLabel;

		var form = document.createElement( 'div' );
		form.className = 'art-lms-course-builder__add';
		form.hidden = true;

		var input = document.createElement( 'input' );
		input.type = 'text';
		input.className = 'regular-text';
		input.placeholder = options.placeholder;

		if ( options.inputId ) {
			input.id = options.inputId;
		}

		if ( options.lessonBlockId ) {
			input.setAttribute( 'data-lesson-title', String( options.lessonBlockId ) );
		}

		var submit = document.createElement( 'button' );
		submit.type = 'button';
		submit.className = 'button button-primary';
		submit.setAttribute( 'data-action', options.submitAction );

		if ( options.lessonBlockId ) {
			submit.setAttribute( 'data-id', String( options.lessonBlockId ) );
		}

		submit.textContent = options.triggerLabel;

		var cancel = document.createElement( 'button' );
		cancel.type = 'button';
		cancel.className = 'button';
		cancel.setAttribute( 'data-action', 'cancel-add' );
		cancel.textContent = i18n.cancel;

		form.appendChild( input );
		form.appendChild( submit );
		form.appendChild( cancel );
		wrap.appendChild( trigger );
		wrap.appendChild( form );

		return wrap;
	}

	function openComposer( composer ) {
		var trigger = composer.querySelector( '.art-lms-course-builder__add-link' );
		var form = composer.querySelector( '.art-lms-course-builder__add' );
		var input = composer.querySelector( 'input' );

		if ( trigger ) {
			trigger.hidden = true;
		}

		if ( form ) {
			form.hidden = false;
		}

		if ( input ) {
			input.focus();
		}
	}

	function closeComposer( composer ) {
		var trigger = composer.querySelector( '.art-lms-course-builder__add-link' );
		var form = composer.querySelector( '.art-lms-course-builder__add' );
		var input = composer.querySelector( 'input' );

		if ( input ) {
			input.value = '';
		}

		if ( form ) {
			form.hidden = true;
		}

		if ( trigger ) {
			trigger.hidden = false;
			trigger.focus();
		}
	}

	function renderBlock( block, index, total ) {
		var card = document.createElement( 'section' );
		card.className = 'art-lms-course-builder__block' + ( 'publish' === block.status ? '' : ' is-draft' ) + ( isCollapsed( block.id ) ? '' : ' is-open' );
		card.setAttribute( 'data-block-id', String( block.id ) );

		var main = document.createElement( 'div' );
		main.className = 'art-lms-course-builder__row';

		var toggle = document.createElement( 'button' );
		toggle.type = 'button';
		toggle.className = 'art-lms-course-builder__toggle';
		toggle.setAttribute( 'data-action', 'toggle-block' );
		toggle.setAttribute( 'data-id', String( block.id ) );
		toggle.setAttribute( 'aria-expanded', card.classList.contains( 'is-open' ) ? 'true' : 'false' );
		toggle.setAttribute( 'aria-label', i18n.toggleBlock );

		var icon = document.createElement( 'span' );
		icon.className = 'art-lms-course-builder__toggle-icon';
		icon.setAttribute( 'aria-hidden', 'true' );
		toggle.appendChild( icon );

		main.appendChild( createMoveButtons( block, 0 === index, index === total - 1 ) );
		main.appendChild( createTitleButton( block ) );

		var count = document.createElement( 'span' );
		count.className = 'art-lms-course-builder__count';
		count.textContent = block.lessons && block.lessons.length ? lessonCountLabel( block.lessons.length ) : i18n.noLessons;
		main.appendChild( count );
		main.appendChild( createMeta( block ) );
		main.appendChild( createActions( block ) );
		main.appendChild( toggle );
		card.appendChild( main );

		var lessons = document.createElement( 'ul' );
		lessons.className = 'art-lms-course-builder__lessons';

		if ( block.lessons && block.lessons.length ) {
			block.lessons.forEach( function ( lesson, lessonIndex ) {
				lessons.appendChild( renderLesson( lesson, lessonIndex, block.lessons.length ) );
			} );
		}

		card.appendChild( lessons );
		card.appendChild( createComposer( {
			triggerLabel: i18n.addLesson,
			placeholder: i18n.lessonTitle,
			submitAction: 'add-lesson',
			lessonBlockId: block.id
		} ) );

		return card;
	}

	function renderStructure( data ) {
		var body = getBody();

		if ( ! body ) {
			return;
		}

		renaming = false;
		body.textContent = '';
		body.appendChild( createToolbar( data ) );

		if ( ! data.blocks || ! data.blocks.length ) {
			var empty = document.createElement( 'p' );
			empty.className = 'art-lms-course-builder__message';
			empty.textContent = i18n.empty;
			body.appendChild( empty );
		} else {
			data.blocks.forEach( function ( block, index ) {
				body.appendChild( renderBlock( block, index, data.blocks.length ) );
			} );
		}

		body.appendChild( createComposer( {
			block: true,
			triggerLabel: i18n.addBlock,
			placeholder: i18n.blockTitle,
			submitAction: 'add-block',
			inputId: 'art-lms-course-builder-block-title'
		} ) );

		syncToolbarToggle();
		syncModeSwitch( !! data.linear );
	}

	function loadStructure() {
		var materialId = getMaterialId();

		if ( ! materialId ) {
			showMessage( i18n.needSave );
			return;
		}

		setBusy( true );

		request( 'admin/materials/' + materialId + '/course' )
			.then( renderStructure )
			.catch( function () {
				showMessage( i18n.loadError );
			} )
			.then( function () {
				setBusy( false );
			} );
	}

	function refreshVisibility() {
		var builder = getBuilder();

		if ( ! builder ) {
			return;
		}

		if ( 'builder' === currentTab() ) {
			builder.hidden = false;
			loadStructure();
			return;
		}

		builder.hidden = true;
	}

	function bindBuilder( builder ) {
		if ( ! builder || builder.getAttribute( 'data-bound' ) === '1' ) {
			return;
		}

		builder.setAttribute( 'data-bound', '1' );
		bindLessonDrag();
		builder.addEventListener( 'mousedown', function ( event ) {
			var handle = event.target.closest( '.art-lms-course-builder__drag' );
			var lesson;
			var block;

			if ( ! handle || ! builder.contains( handle ) || busy || renaming || 0 !== event.button ) {
				return;
			}

			lesson = handle.closest( '.art-lms-course-builder__lesson' );
			block = handle.closest( '.art-lms-course-builder__block' );

			if ( ! lesson || ! block ) {
				return;
			}

			event.preventDefault();
			dragState = {
				id: lesson.getAttribute( 'data-lesson-id' ),
				fromBlockId: block.getAttribute( 'data-block-id' ),
				fromIndex: currentLessonIndex( lesson ),
				startX: event.clientX,
				startY: event.clientY,
				active: false,
				lesson: lesson
			};
		} );
		builder.addEventListener( 'keydown', function ( event ) {
			var input = event.target;

			if ( ! input || 'INPUT' !== input.tagName ) {
				return;
			}

			if ( input.classList.contains( 'art-lms-course-builder__title-input' ) ) {
				if ( 'Enter' === event.key ) {
					event.preventDefault();
					saveRename( input );
				}

				if ( 'Escape' === event.key ) {
					event.preventDefault();
					cancelRename( input );
				}

				return;
			}

			if ( 'Enter' !== event.key ) {
				return;
			}

			event.preventDefault();

			if ( input.id === 'art-lms-course-builder-block-title' ) {
				var addBlock = builder.querySelector( '[data-action="add-block"]' );

				if ( addBlock ) {
					addBlock.click();
				}

				return;
			}

			var blockId = input.getAttribute( 'data-lesson-title' );

			if ( blockId ) {
				var addLesson = builder.querySelector( '[data-action="add-lesson"][data-id="' + blockId + '"]' );

				if ( addLesson ) {
					addLesson.click();
				}
			}
		} );

		builder.addEventListener( 'focusout', function ( event ) {
			var input = event.target;

			if ( ! input || ! input.classList || ! input.classList.contains( 'art-lms-course-builder__title-input' ) ) {
				return;
			}

			window.setTimeout( function () {
				if ( document.activeElement !== input && input.parentNode ) {
					saveRename( input );
				}
			}, 0 );
		} );

		builder.addEventListener( 'click', function ( event ) {
			var toggle = event.target.closest( '[data-action="toggle-block"]' );

			if ( toggle && builder.contains( toggle ) ) {
				var card = toggle.closest( '.art-lms-course-builder__block' );
				var blockId = toggle.getAttribute( 'data-id' );
				var open = ! card.classList.contains( 'is-open' );
				card.classList.toggle( 'is-open', open );
				toggle.setAttribute( 'aria-expanded', open ? 'true' : 'false' );
				setCollapsed( blockId, ! open );
				syncToolbarToggle();
				return;
			}

			var button = event.target.closest( '[data-action]' );

			if ( ! button || ! builder.contains( button ) || busy ) {
				return;
			}

			var action = button.getAttribute( 'data-action' );
			var materialId = getMaterialId();

			if ( 'toggle-all' === action ) {
				setAllBlocksOpen( ! anyBlockOpen() );
				return;
			}

			if ( 'show-add' === action ) {
				var composer = button.closest( '.art-lms-course-builder__composer' );

				if ( composer ) {
					openComposer( composer );
				}

				return;
			}

			if ( 'cancel-add' === action ) {
				var cancelComposer = button.closest( '.art-lms-course-builder__composer' );

				if ( cancelComposer ) {
					closeComposer( cancelComposer );
				}

				return;
			}

			if ( 'add-block' === action ) {
				if ( ! materialId ) {
					showMessage( i18n.needSave );
					return;
				}

				var blockInput = document.getElementById( 'art-lms-course-builder-block-title' );
				setBusy( true );
				request( 'admin/materials/' + materialId + '/course/blocks', {
					method: 'POST',
					body: { title: blockInput ? blockInput.value : '' }
				} )
					.then( renderStructure )
					.catch( function () {
						showMessage( i18n.saveError );
					} )
					.then( function () {
						setBusy( false );
					} );
				return;
			}

			if ( 'add-lesson' === action ) {
				var lessonBlockId = button.getAttribute( 'data-id' );
				var lessonInput = builder.querySelector( '[data-lesson-title="' + lessonBlockId + '"]' );
				setBusy( true );
				request( 'admin/course/blocks/' + lessonBlockId + '/lessons', {
					method: 'POST',
					body: { title: lessonInput ? lessonInput.value : '' }
				} )
					.then( renderStructure )
					.catch( function () {
						showMessage( i18n.saveError );
					} )
					.then( function () {
						setBusy( false );
					} );
				return;
			}

			if ( 'rename' === action ) {
				startRename( button );
				return;
			}

			if ( 'move' === action ) {
				setBusy( true );
				request( 'admin/course/items/' + button.getAttribute( 'data-id' ) + '/move', {
					method: 'POST',
					body: { direction: button.getAttribute( 'data-direction' ) }
				} )
					.then( renderStructure )
					.catch( function () {
						showMessage( i18n.saveError );
					} )
					.then( function () {
						setBusy( false );
					} );
				return;
			}

			if ( 'status' === action ) {
				setBusy( true );
				request( 'admin/course/items/' + button.getAttribute( 'data-id' ) + '/status', {
					method: 'POST',
					body: { status: button.getAttribute( 'data-status' ) }
				} )
					.then( renderStructure )
					.catch( function () {
						showMessage( i18n.saveError );
					} )
					.then( function () {
						setBusy( false );
					} );
				return;
			}

			if ( 'delete' === action ) {
				var itemTitle = button.getAttribute( 'data-title' ) || '';
				var confirmText = 'block' === button.getAttribute( 'data-kind' ) ? i18n.deleteBlock : i18n.deleteLesson;

				if ( ! window.confirm( String( confirmText || '' ).replace( '%s', itemTitle ) ) ) {
					return;
				}

				setBusy( true );
				request( 'admin/course/items/' + button.getAttribute( 'data-id' ), {
					method: 'DELETE'
				} )
					.then( renderStructure )
					.catch( function () {
						showMessage( i18n.saveError );
					} )
					.then( function () {
						setBusy( false );
					} );
			}
		} );
	}

	function mountBlockEditorBuilder() {
		var host = document.querySelector( '.interface-interface-skeleton__content' );
		var template = document.getElementById( 'art-lms-course-builder-template' );

		if ( getBuilder() ) {
			bindBuilder( getBuilder() );
			return true;
		}

		if ( ! host || ! template || ! template.content ) {
			return false;
		}

		host.appendChild( template.content.cloneNode( true ) );
		bindBuilder( getBuilder() );

		return !! getBuilder();
	}

	function mountItemContext() {
		var host = document.querySelector( '.interface-interface-skeleton__content' );
		var template = document.getElementById( 'art-lms-course-item-context-template' );

		if ( document.querySelector( '.art-lms-course-item-context' ) ) {
			return true;
		}

		if ( ! host || ! template || ! template.content ) {
			return false;
		}

		host.insertBefore( template.content.cloneNode( true ), host.firstChild );

		return !! document.querySelector( '.art-lms-course-item-context' );
	}

	function startItemContext() {
		if ( mountItemContext() ) {
			return;
		}

		var tries = 0;
		var timer = window.setInterval( function () {
			tries += 1;

			if ( mountItemContext() || tries > 40 ) {
				window.clearInterval( timer );
			}
		}, 150 );
	}

	function getModeSwitch() {
		return document.getElementById( 'art-lms-course-mode' );
	}

	function isLinearMode() {
		var mode = getModeSwitch();
		var selected = mode ? mode.querySelector( '.art-lms-course-builder__mode-option.is-selected' ) : null;

		return !! ( selected && '1' === selected.getAttribute( 'data-linear' ) );
	}

	function syncModeSwitch( linear ) {
		var mode = getModeSwitch();
		var hint = document.getElementById( 'art-lms-course-mode-hint' );
		var materialId = getMaterialId();

		if ( ! mode ) {
			return;
		}

		mode.querySelectorAll( '.art-lms-course-builder__mode-option' ).forEach( function ( button ) {
			var selected = ( '1' === button.getAttribute( 'data-linear' ) ) === !! linear;
			button.classList.toggle( 'is-selected', selected );
			button.setAttribute( 'aria-checked', selected ? 'true' : 'false' );
			button.disabled = ! materialId;
		} );

		if ( hint ) {
			hint.querySelectorAll( '.art-lms-course-builder__mode-hint-item' ).forEach( function ( item ) {
				item.classList.toggle( 'is-current', ( '1' === item.getAttribute( 'data-linear' ) ) === !! linear );
			} );
		}
	}

	function setModeHintOpen( open ) {
		var button = document.getElementById( 'art-lms-course-mode-hint-btn' );
		var hint = document.getElementById( 'art-lms-course-mode-hint' );

		if ( button ) {
			button.setAttribute( 'aria-expanded', open ? 'true' : 'false' );
		}

		if ( hint ) {
			hint.hidden = ! open;
		}
	}

	function saveModeSwitch( linear ) {
		var status = document.getElementById( 'art-lms-course-mode-status' );
		var materialId = getMaterialId();
		var previous = isLinearMode();

		if ( ! materialId || previous === !! linear ) {
			return;
		}

		syncModeSwitch( linear );

		request( 'admin/materials/' + materialId + '/course/settings', {
			method: 'POST',
			body: { linear: !! linear }
		} ).then( function ( data ) {
			syncModeSwitch( !! ( data && data.linear ) );
			if ( status ) {
				status.hidden = false;
				status.textContent = i18n.settingsSaved || 'Сохранено';
			}
		} ).catch( function () {
			syncModeSwitch( previous );
			if ( status ) {
				status.hidden = false;
				status.textContent = i18n.settingsSaveFailed || 'Не удалось сохранить настройку';
			}
		} );
	}

	function bindLinearSetting() {
		var mode = getModeSwitch();
		var hintBtn = document.getElementById( 'art-lms-course-mode-hint-btn' );
		var hintPinned = false;

		if ( ! mode || mode.getAttribute( 'data-bound' ) === '1' ) {
			return;
		}

		mode.setAttribute( 'data-bound', '1' );
		syncModeSwitch( !! config.linear );

		mode.addEventListener( 'click', function ( event ) {
			var option = event.target.closest( '.art-lms-course-builder__mode-option' );
			var hintButton = event.target.closest( '#art-lms-course-mode-hint-btn' );

			if ( hintButton && mode.contains( hintButton ) ) {
				hintPinned = ! hintPinned;
				setModeHintOpen( hintPinned );
				return;
			}

			if ( ! option || ! mode.contains( option ) || option.disabled ) {
				return;
			}

			saveModeSwitch( '1' === option.getAttribute( 'data-linear' ) );
		} );

		mode.addEventListener( 'keydown', function ( event ) {
			if ( 'ArrowRight' !== event.key && 'ArrowLeft' !== event.key ) {
				return;
			}

			var options = Array.prototype.slice.call( mode.querySelectorAll( '.art-lms-course-builder__mode-option' ) );
			var index = options.indexOf( document.activeElement );

			if ( index < 0 ) {
				return;
			}

			event.preventDefault();
			index = 'ArrowRight' === event.key ? index + 1 : index - 1;

			if ( index < 0 ) {
				index = options.length - 1;
			}

			if ( index >= options.length ) {
				index = 0;
			}

			options[ index ].focus();
			saveModeSwitch( '1' === options[ index ].getAttribute( 'data-linear' ) );
		} );

		if ( hintBtn ) {
			hintBtn.addEventListener( 'mouseenter', function () {
				setModeHintOpen( true );
			} );
			hintBtn.addEventListener( 'focus', function () {
				setModeHintOpen( true );
			} );
			mode.addEventListener( 'mouseleave', function () {
				if ( ! hintPinned && document.activeElement !== hintBtn ) {
					setModeHintOpen( false );
				}
			} );
			hintBtn.addEventListener( 'blur', function () {
				if ( ! hintPinned ) {
					setModeHintOpen( false );
				}
			} );
			document.addEventListener( 'click', function ( event ) {
				if ( ! hintPinned ) {
					return;
				}

				if ( mode.contains( event.target ) ) {
					return;
				}

				hintPinned = false;
				setModeHintOpen( false );
			} );
			document.addEventListener( 'keydown', function ( event ) {
				if ( 'Escape' !== event.key || ! hintPinned ) {
					return;
				}

				hintPinned = false;
				setModeHintOpen( false );
				hintBtn.focus();
			} );
		}
	}

	function start() {
		if ( 'item' === config.screen ) {
			startItemContext();
			return;
		}

		bindLinearSetting();

		if ( getBuilder() ) {
			bindBuilder( getBuilder() );
			refreshVisibility();
			return;
		}

		var tries = 0;
		var timer = window.setInterval( function () {
			tries += 1;
			bindLinearSetting();

			if ( mountBlockEditorBuilder() || tries > 40 ) {
				window.clearInterval( timer );
				bindLinearSetting();
				refreshVisibility();
			}
		}, 150 );
	}

	document.addEventListener( 'art-lms-material-tab', function () {
		bindLinearSetting();
		refreshVisibility();
	} );
	window.addEventListener( 'focus', function () {
		if ( renaming ) {
			return;
		}

		if ( 'item' !== config.screen && 'builder' === currentTab() && getBuilder() && ! getBuilder().hidden ) {
			loadStructure();
		}
	} );

	if ( window.wp && wp.domReady ) {
		wp.domReady( start );
	} else if ( document.readyState === 'loading' ) {
		document.addEventListener( 'DOMContentLoaded', start );
	} else {
		start();
	}
}() );
