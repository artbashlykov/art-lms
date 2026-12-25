( function () {
	'use strict';

	var TABS = [ 'page', 'builder' ];
	var HASH = {
		page: '',
		builder: '#art-lms-constructor'
	};
	var requestedTab = '';
	var restoreListViewOnPage = false;
	var lastListViewTab = '';
	var listViewWatchBound = false;
	var restoreInserterOnPage = false;
	var lastInserterTab = '';
	var inserterWatchBound = false;

	function getTabs() {
		return document.getElementById( 'art-lms-material-tabs' );
	}

	function getMaterialId() {
		var tabs = getTabs();

		if ( tabs && tabs.getAttribute( 'data-material-id' ) ) {
			return parseInt( tabs.getAttribute( 'data-material-id' ), 10 ) || 0;
		}

		if ( window.wp && wp.data && wp.data.select( 'core/editor' ) ) {
			return parseInt( wp.data.select( 'core/editor' ).getCurrentPostId(), 10 ) || 0;
		}

		var match = /(?:\?|&)post=(\d+)/.exec( window.location.search );

		return match ? parseInt( match[1], 10 ) || 0 : 0;
	}

	function storageKey() {
		return 'artLmsMaterialTab:' + String( getMaterialId() || 'new' );
	}

	function tabFromQuery() {
		try {
			var value = new URLSearchParams( window.location.search ).get( 'art_lms_tab' );

			if ( 'settings' === value ) {
				return 'builder';
			}

			return TABS.indexOf( value ) >= 0 ? value : '';
		} catch ( error ) {
			return '';
		}
	}

	function tabFromHash() {
		if ( '#art-lms-constructor' === window.location.hash || '#art-lms-settings' === window.location.hash ) {
			return 'builder';
		}

		return '';
	}

	function incomingTab() {
		return requestedTab || tabFromQuery() || tabFromHash();
	}

	function cleanTabQuery() {
		if ( ! window.history || ! window.history.replaceState ) {
			return;
		}

		try {
			var url = new URL( window.location.href );

			if ( ! url.searchParams.has( 'art_lms_tab' ) ) {
				return;
			}

			url.searchParams.delete( 'art_lms_tab' );
			window.history.replaceState( null, '', url.pathname + url.search + url.hash );
		} catch ( error ) {
			return;
		}
	}

	function storedTab() {
		try {
			var value = window.sessionStorage.getItem( storageKey() );

			if ( 'settings' === value ) {
				return 'builder';
			}

			return TABS.indexOf( value ) >= 0 ? value : '';
		} catch ( error ) {
			return '';
		}
	}

	function rememberTab( tab ) {
		try {
			window.sessionStorage.setItem( storageKey(), tab );
		} catch ( error ) {
			return;
		}
	}

	function interfaceSelect() {
		if ( window.wp && wp.data && wp.data.select( 'core/interface' ) ) {
			return wp.data.select( 'core/interface' );
		}

		return null;
	}

	function interfaceDispatch() {
		if ( window.wp && wp.data && wp.data.dispatch( 'core/interface' ) ) {
			return wp.data.dispatch( 'core/interface' );
		}

		return null;
	}

	function postSelect() {
		if ( window.wp && wp.data && wp.data.select( 'core/edit-post' ) ) {
			return wp.data.select( 'core/edit-post' );
		}

		return null;
	}

	function postDispatch() {
		if ( window.wp && wp.data && wp.data.dispatch( 'core/edit-post' ) ) {
			return wp.data.dispatch( 'core/edit-post' );
		}

		return null;
	}

	function sidebarStateReady() {
		var iface = interfaceSelect();
		var post = postSelect();

		if ( iface && iface.getActiveComplementaryArea ) {
			return undefined !== iface.getActiveComplementaryArea( 'core' );
		}

		return !! ( post && post.isEditorSidebarOpened );
	}

	function isSidebarOpen() {
		var iface = interfaceSelect();
		var post = postSelect();
		var area;
		var sidebar;

		if ( iface && iface.getActiveComplementaryArea ) {
			area = iface.getActiveComplementaryArea( 'core' );
			return !! area;
		}

		if ( post && post.isEditorSidebarOpened ) {
			return !! post.isEditorSidebarOpened();
		}

		sidebar = document.querySelector( '.interface-interface-skeleton__sidebar' );

		return !! ( sidebar && sidebar.getClientRects().length );
	}

	function openPageSidebar() {
		var iface = interfaceDispatch();
		var post = postDispatch();

		if ( iface && iface.enableComplementaryArea ) {
			iface.enableComplementaryArea( 'core', 'edit-post/document' );
			return;
		}

		if ( post && post.openGeneralSidebar ) {
			post.openGeneralSidebar( 'edit-post/document' );
		}
	}

	function currentTab() {
		var tabs = getTabs();

		if ( tabs ) {
			return tabs.getAttribute( 'data-tab' ) || 'page';
		}

		if ( document.body.classList.contains( 'art-lms-material-tab-builder' ) ) {
			return 'builder';
		}

		return 'page';
	}

	function isListViewOpen() {
		var post = postSelect();

		return !! ( post && post.isListViewOpened && post.isListViewOpened() );
	}

	function setListViewOpen( open ) {
		var post = postDispatch();

		if ( post && post.setIsListViewOpened ) {
			post.setIsListViewOpened( !! open );
		}
	}

	function syncListView( tab, attempt ) {
		attempt = attempt || 0;

		if ( ! postSelect() || ! postSelect().isListViewOpened || ! postDispatch() || ! postDispatch().setIsListViewOpened ) {
			if ( attempt < 20 ) {
				window.setTimeout( function () {
					syncListView( currentTab(), attempt + 1 );
				}, 150 );
			}

			return;
		}

		if ( 'page' === tab ) {
			if ( restoreListViewOnPage && ! isListViewOpen() ) {
				setListViewOpen( true );
			}

			restoreListViewOnPage = false;
			lastListViewTab = 'page';
			return;
		}

		if ( 'page' === lastListViewTab || ! lastListViewTab ) {
			restoreListViewOnPage = isListViewOpen();
		}

		if ( isListViewOpen() ) {
			setListViewOpen( false );
		}

		lastListViewTab = tab;
	}

	function bindListViewWatch() {
		if ( listViewWatchBound || ! window.wp || ! wp.data || ! wp.data.subscribe ) {
			return;
		}

		listViewWatchBound = true;
		wp.data.subscribe( function () {
			if ( 'page' !== currentTab() && isListViewOpen() ) {
				setListViewOpen( false );
			}
		} );
	}

	function isInserterOpen() {
		var post = postSelect();

		return !! ( post && post.isInserterOpened && post.isInserterOpened() );
	}

	function setInserterOpen( open ) {
		var post = postDispatch();

		if ( post && post.setIsInserterOpened ) {
			post.setIsInserterOpened( !! open );
		}
	}

	function syncInserter( tab, attempt ) {
		attempt = attempt || 0;

		if ( ! postSelect() || ! postSelect().isInserterOpened || ! postDispatch() || ! postDispatch().setIsInserterOpened ) {
			if ( attempt < 20 ) {
				window.setTimeout( function () {
					syncInserter( currentTab(), attempt + 1 );
				}, 150 );
			}

			return;
		}

		if ( 'page' === tab ) {
			if ( restoreInserterOnPage && ! isInserterOpen() ) {
				setInserterOpen( true );
			}

			restoreInserterOnPage = false;
			lastInserterTab = 'page';
			return;
		}

		if ( 'page' === lastInserterTab || ! lastInserterTab ) {
			restoreInserterOnPage = isInserterOpen();
		}

		if ( isInserterOpen() ) {
			setInserterOpen( false );
		}

		lastInserterTab = tab;
	}

	function bindInserterWatch() {
		if ( inserterWatchBound || ! window.wp || ! wp.data || ! wp.data.subscribe ) {
			return;
		}

		inserterWatchBound = true;
		wp.data.subscribe( function () {
			if ( 'page' !== currentTab() && isInserterOpen() ) {
				setInserterOpen( false );
			}
		} );
	}

	function syncSidebar( tab, attempt ) {
		attempt = attempt || 0;

		if ( ( ! interfaceSelect() && ! postSelect() ) || ! sidebarStateReady() ) {
			if ( attempt < 20 ) {
				window.setTimeout( function () {
					syncSidebar( currentTab(), attempt + 1 );
				}, 150 );
			}

			return;
		}

		if ( 'page' === tab && ! isSidebarOpen() ) {
			openPageSidebar();
		}
	}

	function setTab( tab, updateHash ) {
		if ( 'settings' === tab ) {
			tab = 'builder';
		}

		if ( TABS.indexOf( tab ) < 0 ) {
			tab = 'page';
		}

		var tabs = getTabs();

		if ( tabs ) {
			tabs.setAttribute( 'data-tab', tab );
			tabs.querySelectorAll( '.art-lms-material-tabs__tab' ).forEach( function ( button ) {
				var selected = button.getAttribute( 'data-tab' ) === tab;
				button.classList.toggle( 'is-selected', selected );
				button.setAttribute( 'aria-selected', selected ? 'true' : 'false' );
				button.tabIndex = selected ? 0 : -1;
			} );
		}

		document.body.classList.remove( 'art-lms-material-tab-page', 'art-lms-material-tab-builder', 'art-lms-material-tab-settings' );
		document.body.classList.add( 'art-lms-material-tab-' + tab );
		syncSidebar( tab );
		syncListView( tab );
		syncInserter( tab );

		rememberTab( tab );

		if ( updateHash ) {
			var nextHash = HASH[ tab ];
			if ( nextHash ) {
				if ( window.location.hash !== nextHash ) {
					window.history.replaceState( null, '', nextHash );
				}
			} else if ( window.location.hash ) {
				window.history.replaceState( null, '', window.location.pathname + window.location.search );
			}
		}

		document.dispatchEvent( new CustomEvent( 'art-lms-material-tab', { detail: { tab: tab } } ) );
	}

	function bindTabs( tabs ) {
		if ( ! tabs || tabs.getAttribute( 'data-bound' ) === '1' ) {
			return;
		}

		tabs.setAttribute( 'data-bound', '1' );
		tabs.addEventListener( 'click', function ( event ) {
			var button = event.target.closest( '.art-lms-material-tabs__tab' );

			if ( ! button || ! tabs.contains( button ) ) {
				return;
			}

			setTab( button.getAttribute( 'data-tab' ), true );
		} );

		tabs.addEventListener( 'keydown', function ( event ) {
			if ( 'ArrowRight' !== event.key && 'ArrowLeft' !== event.key ) {
				return;
			}

			var buttons = Array.prototype.slice.call( tabs.querySelectorAll( '.art-lms-material-tabs__tab' ) );
			var index = buttons.indexOf( document.activeElement );

			if ( index < 0 ) {
				return;
			}

			event.preventDefault();
			index = 'ArrowRight' === event.key ? index + 1 : index - 1;

			if ( index < 0 ) {
				index = buttons.length - 1;
			}

			if ( index >= buttons.length ) {
				index = 0;
			}

			buttons[ index ].focus();
			setTab( buttons[ index ].getAttribute( 'data-tab' ), true );
		} );
	}

	function mountBlockEditorTabs() {
		var host = document.querySelector( '.interface-interface-skeleton__content' );
		var template = document.getElementById( 'art-lms-material-tabs-template' );

		if ( getTabs() ) {
			bindTabs( getTabs() );
			return true;
		}

		if ( ! host || ! template || ! template.content ) {
			return false;
		}

		host.insertBefore( template.content.cloneNode( true ), host.firstChild );
		bindTabs( getTabs() );

		return !! getTabs();
	}

	function applyInitialTab() {
		var initial = incomingTab() || storedTab() || 'page';

		setTab( initial, true );
		cleanTabQuery();
		requestedTab = '';
	}

	function start() {
		bindListViewWatch();
		bindInserterWatch();

		if ( getTabs() ) {
			bindTabs( getTabs() );
			applyInitialTab();
			return;
		}

		var tries = 0;
		var timer = window.setInterval( function () {
			tries += 1;

			if ( mountBlockEditorTabs() || tries > 40 ) {
				window.clearInterval( timer );
				applyInitialTab();
			}
		}, 150 );
	}

	requestedTab = incomingTab();

	if ( requestedTab ) {
		rememberTab( requestedTab );
	}

	if ( window.wp && wp.domReady ) {
		wp.domReady( start );
	} else if ( document.readyState === 'loading' ) {
		document.addEventListener( 'DOMContentLoaded', start );
	} else {
		start();
	}
}() );
