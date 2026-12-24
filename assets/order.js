/**
 * Moves the rows of a list: with the mouse, a finger or the keyboard. A row takes with it those below it.
 */
( () => {
	const data = window.openplugOrder;
	const list = document.querySelector( '[data-openplug-order]' ) ?? document.querySelector( '#the-list' );
	if ( ! data || ! list ) {
		return;
	}
	const words = data.words;
	const inTable = list.matches( 'tbody' );
	const make = ( tag, props = {} ) => Object.assign( document.createElement( tag ), props );

	// The line above the list of WordPress.
	if ( inTable && data.hint.length ) {
		const line = make( 'p', { className: 'openplug-order-hint', textContent: `${ data.hint[ 0 ] } ` } );
		if ( data.hint[ 1 ] ) {
			line.append( make( 'a', { href: data.hint[ 1 ], textContent: data.hint[ 2 ] } ) );
		}
		list.closest( 'table' ).before( line );
	}
	if ( ! data.on ) {
		return;
	}

	const isRow = ( row ) => row?.matches?.( inTable ? 'tr[id]:not(.inline-edit-row, .no-items)' : 'li[data-id]' ) ?? false;
	const rows = () => [ ...list.children ].filter( isRow );
	const idOf = ( row ) => Number( row.dataset.id ?? row.id.match( /\d+$/ )?.[ 0 ] );
	const levelOf = ( row ) => Number( row.dataset.level ?? row.className.match( /\blevel-(\d+)/ )?.[ 1 ] ?? 0 );
	const nameOf = ( row ) => ( row.querySelector( '.row-title, .openplug-order-name' ) ?? row ).textContent.trim();

	/** A row with those below it. */
	const branch = ( row ) => {
		const all = rows();
		const from = all.indexOf( row );
		let to = from + 1;
		while ( all[ to ] && levelOf( all[ to ] ) > levelOf( row ) ) {
			to++;
		}
		return all.slice( from, to );
	};
	/** The row beside, with the same parent. */
	const beside = ( row, way ) => {
		const all = rows();
		const level = levelOf( row );
		for ( let at = all.indexOf( row ) + way; all[ at ] && levelOf( all[ at ] ) >= level; at += way ) {
			if ( levelOf( all[ at ] ) === level ) {
				return all[ at ];
			}
		}
		return null;
	};
	/** One place up or down. The others move, not the row: it keeps the finger, and the focus. */
	const step = ( row, other, way ) => {
		const moved = branch( other );
		if ( way < 0 ) {
			branch( row ).at( -1 ).after( ...moved );
		} else {
			row.before( ...moved );
		}
	};
	const putBefore = ( row, other ) => other.before( ...branch( row ) );
	const putAfter = ( row, other ) => {
		const moved = branch( row );
		branch( other ).at( -1 ).after( ...moved );
	};

	// What happened, in a corner, with Undo.
	let said;
	const say = ( text, { undo = '', wrong = false } = {} ) => {
		said?.remove();
		said = make( 'div', { className: `openplug-order-said${ wrong ? ' is-wrong' : '' }` } );
		said.append( make( 'span', { textContent: text } ) );
		if ( undo ) {
			const button = make( 'button', { type: 'button', textContent: words.undo } );
			button.addEventListener( 'click', async () => {
				button.disabled = true;
				try {
					await ask( 'openplug_order_undo', { undo } );
					location.reload();
				} catch ( error ) {
					say( error.message || words.failed, { wrong: true } );
				}
			} );
			said.append( button );
		}
		const close = make( 'button', { type: 'button', textContent: words.close } );
		const mine = said;
		close.addEventListener( 'click', () => mine.remove() );
		said.append( close );
		document.body.append( said );
		window.wp.a11y.speak( text, wrong ? 'assertive' : 'polite' );
		if ( ! wrong ) {
			setTimeout( () => mine.matches( ':hover, :focus-within' ) || mine.remove(), 10000 );
		}
	};

	const ask = async ( action, values ) => {
		const response = await fetch( data.url, { method: 'POST', credentials: 'same-origin', body: new URLSearchParams( { action, _ajax_nonce: data.nonce, key: data.key, ...values } ) } );
		const answer = await response.json().catch( () => null );
		if ( ! answer?.success ) {
			throw new Error( typeof answer?.data === 'string' ? answer.data : '' );
		}
		return answer.data;
	};

	// One at a time, in the order they were made.
	let queue = Promise.resolve();
	let waiting = 0;
	let broken = false;
	const save = ( row, place, other ) => {
		waiting++;
		queue = queue.then( async () => {
			if ( ! broken ) {
				try {
					const answer = await ask( 'openplug_order_move', { id: idOf( row ), place, other, shown: inTable ? rows().map( idOf ).join() : '' } );
					// Quick Edit reads the numbers written in the page: with those of before it would put things back.
					Object.entries( answer.numbers ?? {} ).forEach( ( [ id, number ] ) => {
						const field = document.querySelector( `#inline_${ id } .menu_order` );
						if ( field ) {
							field.textContent = number;
						}
					} );
					if ( waiting === 1 ) {
						say( answer.message, { undo: answer.undo } );
					}
				} catch ( error ) {
					// The rows on the page no longer say the truth: what was saved is what counts.
					broken = true;
					say( error.message || words.failed, { wrong: true } );
					setTimeout( () => location.reload(), 4000 );
				}
			}
			waiting--;
		} );
	};
	window.addEventListener( 'beforeunload', ( event ) => {
		if ( waiting && ! broken ) {
			event.preventDefault();
		}
	} );
	/** Saves where a row is now, beside one of its neighbors. */
	const saveHere = ( row ) => {
		const above = beside( row, -1 );
		const below = beside( row, 1 );
		if ( above ) {
			save( row, 'after', idOf( above ) );
		} else if ( below ) {
			save( row, 'before', idOf( below ) );
		}
	};

	// With the keyboard. Several arrows in a row are saved once.
	let timer;
	let pending;
	const settle = () => {
		clearTimeout( timer );
		if ( pending ) {
			saveHere( pending );
			pending = null;
		}
	};
	const onKey = ( event, row ) => {
		const way = { ArrowUp: -1, ArrowDown: 1 }[ event.key ];
		const end = { Home: 'first', End: 'last' }[ event.key ];
		if ( ! way && ! end ) {
			return;
		}
		event.preventDefault();
		if ( pending && pending !== row ) {
			settle();
		}
		if ( end ) {
			settle();
			let other = null;
			for ( let next = beside( row, end === 'first' ? -1 : 1 ); next; next = beside( next, end === 'first' ? -1 : 1 ) ) {
				other = next;
			}
			if ( other ) {
				( end === 'first' ? putBefore : putAfter )( row, other );
			}
			event.target.focus();
			save( row, end, 0 );
			return;
		}
		const other = beside( row, way );
		if ( ! other ) {
			window.wp.a11y.speak( words.already );
			return;
		}
		step( row, other, way );
		event.target.scrollIntoView( { block: 'nearest' } );
		pending = row;
		clearTimeout( timer );
		timer = setTimeout( settle, 700 );
	};

	// With the mouse or a finger.
	const onDown = ( event, row ) => {
		if ( event.button ) {
			return;
		}
		event.preventDefault();
		event.target.focus();
		settle();
		const handle = event.currentTarget;
		const start = rows();
		const moved = branch( row );
		let y = event.clientY;
		let frame;
		handle.setPointerCapture( event.pointerId );
		document.body.classList.add( 'is-openplug-dragging' );
		moved.forEach( ( one ) => one.classList.add( 'is-openplug-moving' ) );

		const place = () => {
			const up = beside( row, -1 );
			const down = beside( row, 1 );
			const middle = ( other ) => {
				const all = branch( other );
				return ( all[ 0 ].getBoundingClientRect().top + all.at( -1 ).getBoundingClientRect().bottom ) / 2;
			};
			if ( up && y < middle( up ) ) {
				step( row, up, -1 );
			} else if ( down && y > middle( down ) ) {
				step( row, down, 1 );
			}
		};
		// Near the edges, the page goes on by itself.
		const roll = () => {
			const speed = y < 80 ? y - 80 : Math.max( 0, y - window.innerHeight + 80 );
			if ( speed ) {
				window.scrollBy( 0, speed / 5 );
			}
			place();
			frame = requestAnimationFrame( roll );
		};
		frame = requestAnimationFrame( roll );
		const onMove = ( next ) => {
			y = next.clientY;
		};
		const end = ( keep ) => {
			cancelAnimationFrame( frame );
			handle.removeEventListener( 'pointermove', onMove );
			handle.removeEventListener( 'pointerup', onUp );
			handle.removeEventListener( 'pointercancel', onCancel );
			document.removeEventListener( 'keydown', onEscape, true );
			document.body.classList.remove( 'is-openplug-dragging' );
			moved.forEach( ( one ) => one.classList.remove( 'is-openplug-moving' ) );
			const now = rows();
			if ( ! keep ) {
				list.append( ...start );
			} else if ( now.some( ( one, at ) => one !== start[ at ] ) ) {
				saveHere( row );
			}
		};
		const onUp = () => end( true );
		const onCancel = () => end( false );
		const onEscape = ( key ) => {
			if ( key.key === 'Escape' ) {
				key.preventDefault();
				end( false );
			}
		};
		handle.addEventListener( 'pointermove', onMove );
		handle.addEventListener( 'pointerup', onUp );
		handle.addEventListener( 'pointercancel', onCancel );
		document.addEventListener( 'keydown', onEscape, true );
	};

	const help = make( 'p', { id: 'openplug-order-help', className: 'screen-reader-text', textContent: words.help } );
	document.body.append( help );
	const dress = () => rows().forEach( ( row ) => {
		if ( row.querySelector( '.openplug-order-handle' ) ) {
			return;
		}
		const handle = make( 'button', { type: 'button', className: 'openplug-order-handle', innerHTML: '<svg viewBox="0 0 10 16" aria-hidden="true"><path d="M1 1h3v3H1zM6 1h3v3H6zM1 6.500h3v3H1zM6 6.500h3v3H6zM1 12h3v3H1zM6 12h3v3H6z"/></svg>' } );
		handle.setAttribute( 'aria-label', words.handle.replace( '%s', () => nameOf( row ) ) );
		handle.setAttribute( 'aria-describedby', help.id );
		handle.addEventListener( 'pointerdown', ( event ) => onDown( event, row ) );
		handle.addEventListener( 'keydown', ( event ) => onKey( event, row ) );
		const cell = inTable ? row.querySelector( '.column-primary' ) : row;
		cell?.prepend( handle );
	} );
	dress();
	// Quick Edit writes a row again.
	new MutationObserver( dress ).observe( list, { childList: true } );
} )();
