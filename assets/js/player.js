/**
 * TBT Paraphrase — student view. One "Listen" button per pair plays both
 * sentences; starting another stops the first.
 */
( function () {
	'use strict';
	var t = window.tbtprPlayer || { listen: 'Listen', stop: 'Stop' };
	var audio = null;
	var current = null;

	function reset() {
		if ( current ) {
			current.textContent = t.listen;
			current.classList.remove( 'is-playing' );
			current = null;
		}
	}

	document.addEventListener( 'click', function ( e ) {
		var btn = e.target.closest( '.tbtpr-p-listen' );
		if ( ! btn ) {
			return;
		}
		var same = btn === current;
		if ( audio ) {
			audio.pause();
		}
		reset();
		if ( same ) {
			return;
		}
		audio = new Audio( btn.getAttribute( 'data-src' ) );
		audio.addEventListener( 'ended', reset );
		audio.addEventListener( 'error', reset );
		current = btn;
		btn.textContent = t.stop;
		btn.classList.add( 'is-playing' );
		audio.play().catch( reset );
	} );
}() );
