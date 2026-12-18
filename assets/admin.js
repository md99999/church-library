/* Church Library admin scripts. No inline handlers; remote data is only ever
 * inserted with textContent / DOM properties, never innerHTML. */
(function () {
	'use strict';

	var cfg = window.CLIB || {};
	var t = cfg.i18n || {};

	function each(sel, fn, root) {
		Array.prototype.forEach.call((root || document).querySelectorAll(sel), fn);
	}

	function el(tag, attrs, text) {
		var n = document.createElement(tag);
		if (attrs) {
			Object.keys(attrs).forEach(function (k) { n.setAttribute(k, attrs[k]); });
		}
		if (text !== undefined && text !== null) {
			n.textContent = String(text);
		}
		return n;
	}

	/* Confirm destructive forms (the server also requires each form's confirmation box). */
	var confirmText = { merge: t.confirmMerge, fix: t.confirmFix };
	each('form[data-clib-confirm]', function (f) {
		f.addEventListener('submit', function (e) {
			var msg = confirmText[f.getAttribute('data-clib-confirm')] || t.confirmDelete || 'Are you sure?';
			if (!window.confirm(msg)) {
				e.preventDefault();
			}
		});
	});

	/* Data Tools: "select all" boxes tick every row box in the same form. */
	each('input.clib-check-all', function (all) {
		all.addEventListener('change', function () {
			each('input[name="ids[]"]', function (c) { c.checked = all.checked; }, all.form);
		});
	});

	/* Delete-on-uninstall: reveal the warning + typed confirmation only when ticked.
	 * The server enforces the confirmation regardless of this script. */
	var unDel = document.getElementById('clib-uninstall-delete');
	var unBox = document.getElementById('clib-uninstall-confirm');
	if (unDel && unBox) {
		var syncUninstall = function () {
			unBox.hidden = !unDel.checked;
			each('input', function (i) { i.required = unDel.checked; }, unBox);
		};
		unDel.addEventListener('change', syncUninstall);
		syncUninstall();
	}

	/* Bulk edit: select all on page, live count, scope switch. */
	var bulkForm = document.getElementById('clib-bulk-form');
	if (bulkForm) {
		var all = document.getElementById('clib-check-all');
		var countEl = document.getElementById('clib-bulk-count');
		var rows = function () { return document.querySelectorAll('.clib-row-check'); };
		var refresh = function () {
			var n = 0;
			Array.prototype.forEach.call(rows(), function (c) { if (c.checked) { n++; } });
			if (countEl) { countEl.textContent = String(n); }
			if (all) { all.checked = n > 0 && n === rows().length; }
			var sel = bulkForm.querySelector('input[name="bulk_scope"][value="selected"]');
			if (n > 0 && sel) { sel.checked = true; }
		};
		if (all) {
			all.addEventListener('change', function () {
				Array.prototype.forEach.call(rows(), function (c) { c.checked = all.checked; });
				refresh();
			});
		}
		Array.prototype.forEach.call(rows(), function (c) { c.addEventListener('change', refresh); });
		refresh();
	}

	/* Print button. */
	each('.clib-print', function (b) {
		b.addEventListener('click', function () { window.print(); });
	});

	/* Show music-only fields for music media types. */
	var media = document.getElementById('clib-media');
	function toggleMusic() {
		var opt = media && media.options[media.selectedIndex];
		var isMusic = !!(opt && opt.getAttribute('data-music') === '1');
		each('.clib-music-only', function (box) {
			box.hidden = !isMusic;
			each('select', function (s) { s.disabled = !isMusic; }, box);
		});
	}
	if (media) {
		media.addEventListener('change', toggleMusic);
		toggleMusic();
	}

	/* Filter buildings by selected church (within the same form). */
	each('select.clib-church', function (church) {
		var form = church.form;
		var building = form && form.querySelector('select.clib-building');
		if (!building) {
			return;
		}
		function filter() {
			var c = church.value;
			Array.prototype.forEach.call(building.options, function (o) {
				var p = o.getAttribute('data-church');
				var show = !o.value || !c || !p || p === '0' || p === c;
				o.hidden = !show;
				o.disabled = !show;
			});
			var sel = building.options[building.selectedIndex];
			if (sel && sel.disabled) {
				building.value = '';
			}
		}
		church.addEventListener('change', filter);
		filter();
	});

	/* Filter rooms by selected building (within the same form). */
	each('select.clib-room', function (room) {
		var form = room.form;
		var building = form && form.querySelector('select.clib-building');
		if (!building) {
			return;
		}
		function filterRooms() {
			var b = building.value;
			var numeric = /^[0-9]+$/.test(b);
			Array.prototype.forEach.call(room.options, function (o) {
				var p = o.getAttribute('data-building');
				var show = !p || p === '0' || !numeric || p === b;
				o.hidden = !show;
				o.disabled = !show;
			});
			var sel = room.options[room.selectedIndex];
			if (sel && sel.disabled) {
				room.value = '';
			}
		}
		building.addEventListener('change', filterRooms);
		filterRooms();
	});

	/* Item image from the WordPress Media Library (only shown to users with
	 * upload_files; the server checks the chosen id again on save). */
	var mediaId = document.getElementById('clib-media-image-id');
	var mediaBtn = document.getElementById('clib-media-pick');
	var imageFile = document.getElementById('clib-image-file');
	var mediaFrame = null;
	var mediaMimes = ['image/jpeg', 'image/png', 'image/gif', 'image/webp'];
	function clearMediaPick() {
		if (mediaId) { mediaId.value = ''; }
	}
	function showPreview(src, note) {
		var prev = document.getElementById('clib-cover-preview');
		if (!prev) { return; }
		prev.textContent = '';
		if (src) { prev.appendChild(el('img', { src: src, alt: '' })); }
		if (note) { prev.appendChild(el('p', { 'class': 'description' }, note)); }
	}
	if (mediaBtn && mediaId && window.wp && wp.media) {
		mediaBtn.addEventListener('click', function (e) {
			e.preventDefault();
			if (!mediaFrame) {
				mediaFrame = wp.media({
					title: t.mediaTitle || '',
					button: { text: t.mediaButton || '' },
					library: { type: mediaMimes },
					multiple: false
				});
				mediaFrame.on('select', function () {
					var a = mediaFrame.state().get('selection').first();
					a = a ? a.toJSON() : null;
					var id = a ? parseInt(a.id, 10) : 0;
					if (!a || !(id > 0) || mediaMimes.indexOf(String(a.mime || '')) === -1) {
						clearMediaPick();
						showPreview('', t.mediaBadType || '');
						return;
					}
					mediaId.value = String(id);
					if (imageFile) { imageFile.value = ''; }
					var prov = document.getElementById('clib-cover-provider');
					var ref = document.getElementById('clib-cover-ref');
					if (prov) { prov.value = ''; }
					if (ref) { ref.value = ''; }
					var src = (a.sizes && a.sizes.thumbnail && a.sizes.thumbnail.url) || a.url || '';
					showPreview(/^https?:\/\//.test(src) ? src : '', t.mediaChosen || '');
				});
			}
			mediaFrame.open();
		});
	} else if (mediaBtn) {
		mediaBtn.hidden = true;
	}
	if (imageFile) {
		imageFile.addEventListener('change', function () {
			if (imageFile.value) { clearMediaPick(); }
		});
	}

	/* Title / ISBN lookup. */
	var box = document.getElementById('clib-lookup-results');
	function setField(id, value) {
		var f = document.getElementById(id);
		if (f && value) {
			f.value = String(value).slice(0, parseInt(f.getAttribute('maxlength') || '10000', 10));
		}
	}

	function applyResult(r) {
		setField('clib-title', r.title);
		setField('clib-creator', r.creator);
		setField('clib-publisher', r.publisher);
		setField('clib-identifier', r.identifier);
		var desc = document.getElementById('clib-desc');
		if (desc && r.description && !desc.value) {
			desc.value = r.description;
		}
		var prov = document.getElementById('clib-cover-provider');
		var ref = document.getElementById('clib-cover-ref');
		var prev = document.getElementById('clib-cover-preview');
		if (prov && ref) {
			prov.value = r.cover_ref ? r.provider : '';
			ref.value = r.cover_ref || '';
			if (r.cover_ref) { clearMediaPick(); }
		}
		if (prev && r.cover_ref && r.cover_thumb && /^https:\/\//.test(r.cover_thumb)) {
			prev.textContent = '';
			prev.appendChild(el('img', { src: r.cover_thumb, alt: '' }));
			prev.appendChild(el('p', { 'class': 'description' }, t.coverChosen || ''));
		}
		box.hidden = true;
	}

	function render(data) {
		box.textContent = '';
		box.hidden = false;
		(Array.isArray(data.problems) ? data.problems : []).forEach(function (p) {
			box.appendChild(el('p', { 'class': 'clib-lookup-problem' }, p));
		});
		if (data.local && data.local.length) {
			box.appendChild(el('p', { 'class': 'clib-local-head' }, t.inCatalog || ''));
			var ul = el('ul');
			data.local.forEach(function (m) {
				var li = el('li');
				var a = el('a', { href: m.url, target: '_blank', rel: 'noopener' }, m.item_code + ' - ' + m.title);
				li.appendChild(a);
				ul.appendChild(li);
			});
			box.appendChild(ul);
		}
		if (!data.remote || !data.remote.length) {
			box.appendChild(el('p', null, t.noResults || ''));
			return;
		}
		var list = el('ul', { 'class': 'clib-results' });
		data.remote.forEach(function (r) {
			var li = el('li');
			if (r.cover_thumb && /^https:\/\//.test(r.cover_thumb)) {
				var im = el('img', { src: r.cover_thumb, alt: '', loading: 'lazy' });
				im.addEventListener('error', function () { im.hidden = true; });
				li.appendChild(im);
			}
			var info = el('div');
			info.appendChild(el('strong', null, r.title));
			var meta = [r.creator, r.publisher, r.year, r.identifier].filter(Boolean).join(' · ');
			info.appendChild(el('div', { 'class': 'description' }, meta + (r.provider_label ? ' (' + r.provider_label + ')' : '')));
			if (typeof r.score === 'number' && isFinite(r.score)) {
				info.appendChild(el('span', { 'class': 'clib-score' }, Math.max(0, Math.min(100, Math.round(r.score))) + '% ' + (t.match || 'match')));
			}
			li.appendChild(info);
			var btn = el('button', { type: 'button', 'class': 'button button-small' }, t.use || 'Use');
			btn.addEventListener('click', function () { applyResult(r); });
			li.appendChild(btn);
			list.appendChild(li);
		});
		box.appendChild(list);
		/* Source credits (for example Google Books). */
		(Array.isArray(data.credits) ? data.credits : []).forEach(function (c) {
			if (!c || typeof c.text !== 'string') { return; }
			var p = el('p', { 'class': 'clib-credit' });
			if (typeof c.url === 'string' && /^https:\/\//.test(c.url)) {
				p.appendChild(el('a', { href: c.url, target: '_blank', rel: 'noopener noreferrer' }, String(c.name || '')));
				p.appendChild(document.createTextNode(' '));
			}
			p.appendChild(document.createTextNode(c.text));
			box.appendChild(p);
		});
	}

	function lookup(type, query) {
		if (!box) {
			return;
		}
		box.hidden = false;
		box.textContent = t.searching || '...';
		var body = new URLSearchParams();
		body.append('action', 'clib_lookup');
		body.append('nonce', cfg.lookupNonce || '');
		body.append('type', type);
		body.append('q', query);
		var mediaSel = document.getElementById('clib-media');
		// The server decides which sources suit this media type (from its List of Values entry).
		body.append('media_type_id', mediaSel && /^[0-9]+$/.test(mediaSel.value) ? mediaSel.value : '');
		body.append('author', ((document.getElementById('clib-creator') || {}).value || '').slice(0, 255));
		fetch(cfg.ajaxUrl, {
			method: 'POST',
			credentials: 'same-origin',
			headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
			body: body.toString()
		}).then(function (res) {
			return res.json();
		}).then(function (json) {
			if (json && json.success) {
				render(json.data || {});
			} else {
				box.textContent = (json && json.data && json.data.message) ? json.data.message : (t.error || 'Error');
			}
		}).catch(function () {
			box.textContent = t.error || 'Error';
		});
	}

	// Show / hide an API key field so a pasted key can be checked before saving.
	each('.clib-reveal', function (btn) {
		var input = document.getElementById(btn.getAttribute('aria-controls') || '');
		if (!input || !input.classList.contains('clib-secret')) {
			return;
		}
		var showText = btn.textContent;
		btn.addEventListener('click', function () {
			var show = input.type === 'password';
			input.type = show ? 'text' : 'password';
			btn.setAttribute('aria-pressed', show ? 'true' : 'false');
			btn.textContent = show ? (t.hide || 'Hide') : showText;
		});
	});

	var lt = document.getElementById('clib-lookup-title');
	var li = document.getElementById('clib-lookup-isbn');
	var hint = document.getElementById('clib-lookup-hint');
	var sources = (cfg.lookupSources && typeof cfg.lookupSources === 'object') ? cfg.lookupSources : {};
	var KINDS = ['book', 'video', 'music', 'recording', 'all', 'none'];
	var webBox = document.getElementById('clib-web-search');
	var pepper = document.getElementById('clib-search-pepper');
	/* Fixed https base taken from the server-rendered link; only the query string is ours. */
	var pepperBase = pepper ? String(pepper.getAttribute('href') || '') : '';

	/* Point the link at the typed title. The title is encoded as one query value,
	 * control characters are dropped and the length is capped. */
	function updatePepper() {
		if (!pepper || !/^https:\/\/www\.jwpepper\.com\/s$/.test(pepperBase)) {
			return;
		}
		var title = String((document.getElementById('clib-title') || {}).value || '')
			.replace(/[\u0000-\u001f\u007f]/g, ' ').replace(/\s+/g, ' ').trim().slice(0, 200);
		pepper.href = title ? pepperBase + '?q=' + encodeURIComponent(title) : pepperBase;
	}
	if (pepper) {
		var titleBox = document.getElementById('clib-title');
		if (titleBox) {
			titleBox.addEventListener('input', updatePepper);
		}
		pepper.addEventListener('click', updatePepper); // Also covers autofill and "Use this".
		pepper.addEventListener('focus', updatePepper);
		updatePepper();
	}

	/* Lookup kind of the chosen media type ('' = none chosen). Only whitelisted values are used. */
	function mediaKind() {
		var opt = media && media.options[media.selectedIndex];
		if (!opt || !/^[0-9]+$/.test(opt.value)) {
			return '';
		}
		var k = opt.getAttribute('data-lookup') || 'all';
		return KINDS.indexOf(k) >= 0 ? k : 'all';
	}

	function names(kind, type) {
		var k = sources[kind];
		var list = k && Array.isArray(k[type]) ? k[type] : [];
		return list.filter(function (n) { return typeof n === 'string' && n !== ''; });
	}

	/* Match the Look up buttons and hint to the chosen media type. Text only, never HTML. */
	function updateLookupUI() {
		var kind = mediaKind();
		var titleSrc = kind ? names(kind, 'title') : [];
		var codeSrc = kind ? names(kind, 'isbn') : [];
		if (lt) {
			lt.disabled = !kind;
			lt.textContent = kind && !titleSrc.length ? (t.checkCatalog || 'Check catalog') : (t.lookTitle || 'Look up');
		}
		if (li) {
			li.disabled = !kind;
			if (kind && !codeSrc.length) {
				li.textContent = t.checkCatalog || 'Check catalog';
			} else if (kind === 'book') {
				li.textContent = t.lookIsbn || 'Look up ISBN';
			} else if (kind === 'music' || kind === 'recording' || kind === 'video') {
				li.textContent = t.lookBarcode || 'Look up barcode';
			} else {
				li.textContent = t.lookCode || 'Look up ISBN / barcode';
			}
		}
		if (hint) {
			if (!kind) {
				hint.textContent = t.chooseType || '';
			} else if (!titleSrc.length) {
				hint.textContent = (kind === 'none' || cfg.lookupEnabled) ? (t.catalogOnly || '') : '';
			} else {
				hint.textContent = (t.searches || '') + ' ' + titleSrc.join(', ');
			}
		}
		// J.W. Pepper search link: sheet music / scores only.
		if (webBox) {
			webBox.hidden = kind !== 'music';
		}
		// Results from another media type's sources no longer apply.
		if (box && !box.hidden) {
			box.hidden = true;
			box.textContent = '';
		}
	}
	if (media && (lt || li)) {
		media.addEventListener('change', updateLookupUI);
		updateLookupUI();
	}

	if (lt) {
		lt.addEventListener('click', function () {
			if (!mediaKind()) {
				if (media) { media.focus(); }
				return;
			}
			lookup('title', (document.getElementById('clib-title') || {}).value || '');
		});
	}
	if (li) {
		li.addEventListener('click', function () {
			if (!mediaKind()) {
				if (media) { media.focus(); }
				return;
			}
			lookup('isbn', (document.getElementById('clib-identifier') || {}).value || '');
		});
	}
})();
