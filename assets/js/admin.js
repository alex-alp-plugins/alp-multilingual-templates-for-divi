/**
 * Dashboard tabs and accessible duplication confirmation.
 *
 * @package ALP_Multilingual_Templates_For_Divi
 */

( function () {
	'use strict';

	const root = document.querySelector( '.alpmtd-wrap' );
	if ( ! root ) {
		return;
	}

	// Native dialog provides modal focus containment and an inert background.
	for ( const form of root.querySelectorAll( '.alpmtd-duplicate-form' ) ) {
		const opener  = form.querySelector( '.alpmtd-duplicate-open' );
		const dialog  = form.querySelector( '.alpmtd-confirm-dialog' );
		const cancel  = form.querySelector( '.alpmtd-duplicate-cancel' );
		const confirm = form.querySelector( '[name="alpmtd_confirmed"]' );
		if ( ! opener || ! dialog || ! cancel || ! confirm ) {
			continue;
		}
		let submitting = false;
		if ( typeof dialog.showModal !== 'function' ) {
			opener.disabled = true;
			continue;
		}

		const openDialog = () => {
			if ( ! submitting && ! dialog.open ) {
				dialog.showModal();
				cancel.focus();
			}
		};

		const cancelDialog = () => {
			if ( ! submitting ) {
				dialog.close();
			}
		};

		const handleEscape = ( event ) => {
			if ( submitting ) {
				event.preventDefault();
			}
		};

		const restoreFocus = () => {
			if ( ! submitting ) {
				opener.focus();
			}
		};

		const handleSubmit = ( event ) => {
			if ( submitting || ! dialog.open || event.submitter !== confirm ) {
				event.preventDefault();
				return;
			}
			submitting = true;
			confirm.setAttribute( 'aria-disabled', 'true' );
			cancel.disabled = true;
			form.setAttribute( 'aria-busy', 'true' );
		};

		// Back/forward cache can restore a previously submitted document.
		const restorePage = ( event ) => {
			if ( ! event.persisted ) {
				return;
			}
			submitting = false;
			confirm.removeAttribute( 'aria-disabled' );
			cancel.disabled = false;
			form.removeAttribute( 'aria-busy' );
			if ( dialog.open ) {
				dialog.close();
			}
		};

		opener.addEventListener( 'click', openDialog );
		cancel.addEventListener( 'click', cancelDialog );
		dialog.addEventListener( 'cancel', handleEscape );
		dialog.addEventListener( 'close', restoreFocus );
		form.addEventListener( 'submit', handleSubmit );
		window.addEventListener( 'pageshow', restorePage );
	}

	const tabs   = Array.from( root.querySelectorAll( '[role="tab"][data-alpmtd-tab]' ) );
	const panels = Array.from( root.querySelectorAll( '[role="tabpanel"][data-alpmtd-panel]' ) );
	if ( ! tabs.length || ! panels.length ) {
		return;
	}

	const activate = ( name, moveFocus, updateHash = true ) => {
		for ( const tab of tabs ) {
			const active = tab.dataset.alpmtdTab === name;
			tab.setAttribute( 'aria-selected', active ? 'true' : 'false' );
			tab.tabIndex = active ? 0 : -1;
			if ( active && moveFocus ) {
				tab.focus();
			}
		}
		for ( const panel of panels ) {
			const active = panel.dataset.alpmtdPanel === name;
			panel.hidden = ! active;
		}
		if ( updateHash && window.history && window.history.replaceState ) {
			const hash = name === 'guide' ? '#alpmtd-how-it-works' : '#alpmtd-template-manager';
			window.history.replaceState( null, '', hash );
		}
	};

	for ( const [ index, tab ] of tabs.entries() ) {
		const handleKey = ( event ) => {
			let next    = null;
			if ( event.key === 'ArrowRight' ) {
				next = ( index + 1 ) % tabs.length;
			}
			if ( event.key === 'ArrowLeft' ) {
				next = ( index - 1 + tabs.length ) % tabs.length;
			}
			if ( event.key === 'Home' ) {
				next = 0;
			}
			if ( event.key === 'End' ) {
				next = tabs.length - 1;
			}
			if ( next === null ) {
				return;
			}
			event.preventDefault();
			activate( tabs[ next ].dataset.alpmtdTab, true );
		};

		tab.addEventListener( 'click', () => activate( tab.dataset.alpmtdTab, false ) );
		tab.addEventListener( 'keydown', handleKey );
	}

	// The POST/redirect result belongs to the Manager panel. Preserve its
	// fragment so the browser scrolls to the contextual feedback, not the table.
	const initialHash = window.location.hash;
	activate( initialHash === '#alpmtd-how-it-works' ? 'guide' : 'manager', false, initialHash !== '#alpmtd-action-feedback' );
}() );
