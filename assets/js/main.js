/**
 * Credera Auto Spa — front-end behaviour.
 * Server data is only ever inserted with textContent (no innerHTML) to prevent XSS.
 */
(function () {
	'use strict';

	var cfg = window.csBooking || { i18n: {} };
	var t = cfg.i18n || {};

	/* ---------- Mobile navigation ---------- */
	var toggle = document.querySelector('.nav-toggle');
	var nav = document.getElementById('primary-nav');

	// The mobile menu opens right under the header, wherever that is on screen
	// (top bar, WP admin bar and scroll position all move it).
	function placeNav() {
		var head = document.querySelector('.site-header');
		if (head && nav) {
			nav.style.setProperty('--nav-top', Math.max(0, Math.round(head.getBoundingClientRect().bottom)) + 'px');
		}
	}

	function setNav(open) {
		if (!toggle || !nav) { return; }
		if (open) { placeNav(); }
		toggle.setAttribute('aria-expanded', String(open));
		nav.classList.toggle('is-open', open);
		document.body.classList.toggle('nav-open', open);
	}

	if (toggle && nav) {
		toggle.addEventListener('click', function () {
			setNav(toggle.getAttribute('aria-expanded') !== 'true');
		});
		nav.addEventListener('click', function (e) {
			if (e.target.closest('a')) { setNav(false); }
		});
		document.addEventListener('keydown', function (e) {
			if (e.key === 'Escape') { setNav(false); }
		});
		window.addEventListener('resize', function () {
			if (window.innerWidth > 960) { setNav(false); } else if (nav.classList.contains('is-open')) { placeNav(); }
		});
	}

	/* ---------- Header shadow on scroll ---------- */
	var header = document.querySelector('.site-header');
	function onScroll() {
		if (header) { header.classList.toggle('is-scrolled', window.scrollY > 8); }
	}
	window.addEventListener('scroll', onScroll, { passive: true });
	onScroll();

	/* ---------- Hero video: respect reduced-motion ---------- */
	var heroVideo = document.querySelector('.hero__video');
	if (heroVideo && window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
		heroVideo.removeAttribute('autoplay');
		heroVideo.pause();
	}

	/* ---------- Vehicle-type pricing (packages section + booking form stay in sync) ---------- */
	function money(n) {
		var whole = Math.round(n * 100) % 100 === 0;
		return '$' + n.toLocaleString('en-US', { minimumFractionDigits: whole ? 0 : 2, maximumFractionDigits: 2 });
	}

	// Same formula as cs_vehicle_price() in inc/packages.php, so the page never shows a different price than is charged.
	function vehiclePrice(base, pct) {
		return Math.round(base * (100 + pct)) / 100;
	}

	var vehiclePct = 0;
	var vehicleType = '';
	var onVehicleChange = null; // Set by the booking form to refresh its totals.

	// src: the clicked switch button or vehicle radio; carries data-pct and data-duration.
	function setVehicle(src) {
		var type = src.getAttribute('data-vtype') || src.value;
		var changed = vehicleType !== '' && vehicleType !== type;
		vehicleType = type;
		vehiclePct = Number(src.getAttribute('data-pct')) || 0;
		var duration = src.getAttribute('data-duration');
		if (duration) {
			document.querySelectorAll('.package__time').forEach(function (n) { n.textContent = duration; });
		}
		document.querySelectorAll('.vtype-switch__btn').forEach(function (b) {
			var on = b.getAttribute('data-vtype') === type;
			b.setAttribute('aria-checked', String(on));
			b.tabIndex = on ? 0 : -1;
		});
		document.querySelectorAll('input[name="cs_vehicle_type"]').forEach(function (r) { r.checked = r.value === type; });
		document.querySelectorAll('.package__amount[data-base], .pkg-option__price[data-base]').forEach(function (n) {
			n.textContent = money(vehiclePrice(Number(n.getAttribute('data-base')) || 0, vehiclePct));
		});
		if (onVehicleChange) { onVehicleChange(changed); }
	}

	function syncVehicleFromForm() {
		var src = document.querySelector('input[name="cs_vehicle_type"]:checked') || document.querySelector('.vtype-switch__btn[aria-checked="true"]');
		if (src) { setVehicle(src); }
	}

	var switchBtns = Array.prototype.slice.call(document.querySelectorAll('.vtype-switch__btn'));
	switchBtns.forEach(function (btn, i) {
		btn.addEventListener('click', function () { setVehicle(btn); });
		// Radio-group keyboard behaviour: arrows move between vehicle types.
		btn.addEventListener('keydown', function (e) {
			var step = (e.key === 'ArrowRight' || e.key === 'ArrowDown') ? 1 : (e.key === 'ArrowLeft' || e.key === 'ArrowUp') ? -1 : 0;
			if (!step) { return; }
			e.preventDefault();
			var next = switchBtns[(i + step + switchBtns.length) % switchBtns.length];
			next.click();
			next.focus();
		});
	});
	document.addEventListener('change', function (e) {
		if (e.target.name === 'cs_vehicle_type') { setVehicle(e.target); }
	});
	syncVehicleFromForm();

	/* ---------- Booking form ---------- */
	var form = document.getElementById('cs-booking-form');
	if (!form) { return; }

	var dateInput = form.querySelector('#cs-date');
	var slotsBox = form.querySelector('#cs-slots');
	var statusBox = form.querySelector('.form-status');
	var submitBtn = form.querySelector('button[type="submit"]');
	var requestId = 0;

	// "Book This Package" buttons preselect the package.
	document.querySelectorAll('[data-book-package]').forEach(function (btn) {
		btn.addEventListener('click', function () {
			var id = btn.getAttribute('data-book-package');
			form.querySelectorAll('input[name="cs_package"]').forEach(function (radio) {
				if (radio.value === id) { radio.checked = true; }
			});
			updateSummary();
		});
	});

	function el(tag, className, text) {
		var node = document.createElement(tag);
		if (className) { node.className = className; }
		if (text !== undefined) { node.textContent = text; }
		return node;
	}

	function slotMessage(msg, isError) {
		slotsBox.textContent = '';
		slotsBox.appendChild(el('p', 'slots__msg' + (isError ? ' is-error' : ''), msg));
		if (summaryBox) { updateSummary(); }
	}

	function showStatus(msg, type) {
		statusBox.textContent = '';
		if (!msg) { statusBox.className = 'form-status'; return; }
		statusBox.className = 'form-status form-status--' + type;
		statusBox.textContent = msg;
	}

	function post(data) {
		return fetch(cfg.ajaxUrl, { method: 'POST', body: data, credentials: 'same-origin' })
			.then(function (r) { return r.json().catch(function () { return null; }); });
	}

	var summaryBox = form.querySelector('#cs-pay-summary');
	var deposit = Number(cfg.deposit) || 0;
	var MAX_CARS = 10; // Matches cs_process_booking().
	var dayLeftNow = MAX_CARS;

	function chosenTimes() {
		return form.querySelectorAll('input[name="cs_time[]"]:checked');
	}

	// Car-count input for a slot checkbox (only slots with 2+ spots have one).
	function qtyInput(box) {
		var cell = box.closest('.slot-cell');
		return cell ? cell.querySelector('.slot-cars input') : null;
	}

	function carsAt(box) {
		var qty = qtyInput(box);
		return qty ? Math.max(1, parseInt(qty.value, 10) || 1) : 1;
	}

	// Total cars across all chosen slots.
	function totalCars() {
		var sum = 0;
		chosenTimes().forEach(function (box) { sum += carsAt(box); });
		return sum;
	}

	function summaryLine(label, value, strong) {
		var row = el('p', 'pay-summary__row' + (strong ? ' is-strong' : ''));
		row.appendChild(el('span', '', label));
		row.appendChild(el('span', '', value));
		return row;
	}

	// Live total / advance / balance under the form.
	function updateSummary() {
		var count = totalCars();
		var pkg = form.querySelector('input[name="cs_package"]:checked');
		summaryBox.textContent = '';
		if (!count) { summaryBox.hidden = true; return; }
		summaryBox.hidden = false;
		summaryBox.appendChild(el('p', 'pay-summary__count', t.selected.replace('%d', count)));
		if (pkg) {
			var each = vehiclePrice(Number(pkg.getAttribute('data-price')) || 0, vehiclePct);
			var total = each * count;
			var vtype = form.querySelector('input[name="cs_vehicle_type"]:checked');
			var vname = vtype ? vtype.closest('.vtype-option').querySelector('.vtype-option__name').textContent : '';
			summaryBox.appendChild(summaryLine(t.perCar + (vname ? ' (' + vname + ')' : ''), money(each)));
			summaryBox.appendChild(summaryLine(t.total, money(total)));
			if (deposit > 0) {
				summaryBox.appendChild(summaryLine(t.dueNow, money(deposit * count), true));
				summaryBox.appendChild(summaryLine(t.balance, money(Math.max(0, total - deposit * count))));
			}
		}
	}

	var slotFree = {}; // time => free bays on the chosen day (from the server).

	// Slots a car starting at this checkbox's time keeps a bay busy in (trucks run into the next slot).
	function covers(box) {
		return (box.getAttribute('data-covers') || box.value).split(',');
	}

	// Most cars this slot can still take, given the customer's other picks: the busiest slot
	// the wash runs into decides, and the day limit caps it. Same rules as cs_check_availability().
	function slotRoom(box) {
		var used = {};
		var otherCars = 0;
		chosenTimes().forEach(function (b) {
			if (b === box) { return; }
			var n = carsAt(b);
			otherCars += n;
			covers(b).forEach(function (tm) { used[tm] = (used[tm] || 0) + n; });
		});
		var room = dayLeftNow - otherCars;
		covers(box).forEach(function (tm) { room = Math.min(room, (slotFree[tm] || 0) - (used[tm] || 0)); });
		return Math.max(0, room);
	}

	function leftText(n) {
		return n < 1 ? t.full : (n === 1 ? t.oneLeft : n + ' ' + t.left);
	}

	// Keep every slot, its spots-left badge and its car picker in line with what is still free.
	function enforceDayLimit() {
		form.querySelectorAll('input[name="cs_time[]"]').forEach(function (box) {
			var full = box.getAttribute('data-full') === '1';
			var room = full ? 0 : slotRoom(box);
			var qty = qtyInput(box);
			if (box.checked && room < 1) { box.checked = false; } // e.g. a restored pick that no longer fits.
			if (qty && (!box.checked || carsAt(box) > room)) { qty.value = String(Math.max(1, box.checked ? room : 1)); }
			box.disabled = full || (!box.checked && room < 1);
			var label = box.closest('.slot');
			label.classList.toggle('is-capped', !full && box.disabled);
			if (!full) { label.querySelector('.slot__left').textContent = leftText(room); }

			if (!qty) { return; }
			var picker = qty.parentNode;
			var n = carsAt(box);
			picker.hidden = !box.checked;
			qty.disabled = !box.checked;
			picker.querySelector('.slot-cars__count').textContent = n === 1 ? t.oneCar : t.nCars.replace('%d', n);
			picker.querySelector('[data-step="-1"]').disabled = n <= 1;
			picker.querySelector('[data-step="1"]').disabled = n >= room;
		});
	}

	// A different vehicle changes the wash length, so which times fit: reload them (picks are kept where they fit).
	onVehicleChange = function (changed) {
		updateSummary();
		if (changed && dateInput.value) { loadSlots(); }
	};

	form.addEventListener('change', function (e) {
		if (e.target.name === 'cs_time[]') {
			var qty = qtyInput(e.target);
			if (qty && !e.target.checked) { qty.value = '1'; } // Unticking a slot drops its extra cars.
			enforceDayLimit();
		}
		if (e.target.name === 'cs_time[]' || e.target.name === 'cs_package') { updateSummary(); }
	});

	// − / + buttons under a chosen slot.
	slotsBox.addEventListener('click', function (e) {
		var btn = e.target.closest('.slot-cars__btn');
		if (!btn || btn.disabled) { return; }
		var qty = btn.parentNode.querySelector('input');
		var box = btn.closest('.slot-cell').querySelector('input[name="cs_time[]"]');
		var n = (parseInt(qty.value, 10) || 1) + Number(btn.getAttribute('data-step'));
		qty.value = String(Math.max(1, Math.min(n, slotRoom(box))));
		enforceDayLimit();
		updateSummary();
	});

	// The − / + control shown under a chosen slot with room for more than one car.
	function carsPicker(s) {
		var picker = el('div', 'slot-cars');
		picker.hidden = true;
		picker.setAttribute('role', 'group');
		picker.setAttribute('aria-label', t.carsHere + ' — ' + s.label);
		var minus = el('button', 'slot-cars__btn', '−');
		minus.type = 'button';
		minus.setAttribute('data-step', '-1');
		minus.setAttribute('aria-label', t.fewerCars.replace('%s', s.label));
		var plus = el('button', 'slot-cars__btn', '+');
		plus.type = 'button';
		plus.setAttribute('data-step', '1');
		plus.setAttribute('aria-label', t.moreCars.replace('%s', s.label));
		var qty = el('input');
		qty.type = 'hidden';
		qty.name = 'cs_qty[' + s.time + ']';
		qty.value = '1';
		qty.disabled = true;
		var count = el('span', 'slot-cars__count', t.oneCar);
		count.setAttribute('aria-live', 'polite');
		picker.appendChild(minus);
		picker.appendChild(count);
		picker.appendChild(plus);
		picker.appendChild(qty);
		return picker;
	}

	var renderedDate = '';

	// keep: time => cars chosen before a reload of the same day, restored where they still fit.
	function renderSlots(slots, dayLeft, dayLimit, keep, free) {
		keep = keep || {};
		slotFree = free || {};
		renderedDate = dateInput.value;
		slotsBox.textContent = '';
		// Cars this booking may still take: washes left today, and never more than the server's 10 per booking.
		dayLeftNow = Math.min(MAX_CARS, typeof dayLeft === 'number' ? dayLeft : Infinity);
		if (!slots || !slots.length) { slotMessage(t.noSlots, true); return; }
		var dayFull = typeof dayLeft === 'number' && dayLeft < 1;
		if (!dayFull && typeof dayLeft === 'number' && typeof dayLimit === 'number') {
			slotsBox.appendChild(el('p', 'slots__day', t.dayLeft.replace('%1$s', dayLeft).replace('%2$s', dayLimit)));
		}

		var grid = el('div', 'slots__grid');
		grid.setAttribute('role', 'group');
		grid.setAttribute('aria-label', t.timeLabel);
		var anyFree = false;
		var kept = 0;
		var room = dayLeftNow;

		slots.forEach(function (s) {
			var full = s.left < 1;
			if (!full) { anyFree = true; }
			var cell = el('div', 'slot-cell');
			var label = el('label', 'slot' + (full ? ' is-full' : (s.left === 1 ? ' is-low' : '')));
			var input = el('input');
			input.type = 'checkbox';
			input.name = 'cs_time[]';
			input.value = s.time;
			input.disabled = full;
			input.setAttribute('data-full', full ? '1' : '0');
			input.setAttribute('data-covers', (s.covers || [s.time]).join(','));
			label.appendChild(input);
			label.appendChild(el('span', 'slot__time', s.label));
			label.appendChild(el('small', 'slot__left', full ? t.full : (s.left === 1 ? t.oneLeft : s.left + ' ' + t.left)));
			cell.appendChild(label);
			var picker = s.left > 1 ? carsPicker(s) : null;
			if (picker) { cell.appendChild(picker); }

			var want = keep[s.time] ? Math.min(keep[s.time], s.left, room - kept) : 0;
			if (!full && want > 0) {
				input.checked = true;
				if (picker) { picker.querySelector('input').value = String(want); }
				kept += picker ? want : 1;
			}
			grid.appendChild(cell);
		});

		slotsBox.appendChild(grid);
		enforceDayLimit();
		updateSummary();
		if (!anyFree) { slotsBox.appendChild(el('p', 'slots__msg is-error', dayFull ? t.dayFull : t.allFull)); }
	}

	function loadSlots() {
		var date = dateInput.value;
		if (!date) { slotMessage(t.pickDate); return; }
		var id = ++requestId;
		// Same day again (e.g. after "slot just taken"): remember the picks before the grid is cleared.
		var keep = {};
		if (date === renderedDate) {
			chosenTimes().forEach(function (box) { keep[box.value] = carsAt(box); });
		}
		slotMessage(t.loading);

		var data = new FormData();
		data.append('action', 'cs_get_slots');
		data.append('nonce', cfg.slotsNonce);
		data.append('date', date);
		data.append('vehicle_type', vehicleType);

		post(data).then(function (res) {
			if (id !== requestId) { return; }
			if (!res || !res.success) {
				slotMessage((res && res.data && res.data.message) || t.error, true);
				return;
			}
			renderSlots(res.data.slots, res.data.dayLeft, res.data.dayLimit, keep, res.data.free);
		}).catch(function () {
			if (id === requestId) { slotMessage(t.error, true); }
		});
	}

	// Replace the no-JS dropdown with live availability.
	slotMessage(t.pickDate);
	dateInput.addEventListener('change', loadSlots);
	if (dateInput.value) { loadSlots(); }

	// Coming back from the payment page with the Back button: re-enable the form and refresh slots.
	window.addEventListener('pageshow', function (e) {
		if (!e.persisted) { return; }
		submitBtn.disabled = false;
		submitBtn.classList.remove('is-loading');
		showStatus('');
		if (dateInput.value) { loadSlots(); }
	});

	function markInvalid(field, bad) {
		if (field) { field.classList.toggle('is-invalid', bad); field.setAttribute('aria-invalid', bad ? 'true' : 'false'); }
	}

	// Steps 1–2: what is being booked (all the cart needs).
	function validateChoice() {
		var errors = [];
		if (!form.querySelector('input[name="cs_vehicle_type"]:checked')) { errors.push(t.needVehicle); }
		if (!form.querySelector('input[name="cs_package"]:checked')) { errors.push(t.needPackage); }
		markInvalid(dateInput, !dateInput.value);
		if (!dateInput.value) { errors.push(t.needDate); }
		var count = totalCars();
		if (!count) { errors.push(t.needTime); } else if (count > dayLeftNow) { errors.push(t.tooMany); }
		return errors;
	}

	function validate() {
		var errors = validateChoice();
		var name = form.querySelector('#cs-name');
		var phone = form.querySelector('#cs-phone');
		var email = form.querySelector('#cs-email');
		var digits = phone.value.replace(/\D/g, '').length;

		if (form.querySelector('input[name="cs_pay_method"]') && !form.querySelector('input[name="cs_pay_method"]:checked')) { errors.push(t.needPay); }

		var badName = name.value.trim().length < 2;
		markInvalid(name, badName);
		if (badName) { errors.push(t.needName); }

		var badPhone = digits < 10 || digits > 15;
		markInvalid(phone, badPhone);
		if (badPhone) { errors.push(t.needPhone); }

		var badEmail = !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email.value.trim());
		markInvalid(email, badEmail);
		if (badEmail) { errors.push(t.needEmail); }

		return errors;
	}

	function showSuccess(data) {
		var card = form.parentNode;
		var box = el('div', 'booking-success');
		box.setAttribute('role', 'status');
		box.setAttribute('tabindex', '-1');
		box.appendChild(el('span', 'booking-success__icon', '✓'));
		box.appendChild(el('h3', 'booking-success__title', t.successHead));

		var ref = el('p', 'booking-success__ref', t.refLabel + ' ');
		ref.appendChild(el('strong', '', data.ref));
		box.appendChild(ref);

		var list = el('ul', 'booking-success__summary');
		(data.summary || []).forEach(function (line) { list.appendChild(el('li', '', line)); });
		box.appendChild(list);
		box.appendChild(el('p', '', data.message));

		var again = el('button', 'btn btn--outline', t.bookAnother);
		again.type = 'button';
		again.addEventListener('click', function () {
			box.remove();
			form.hidden = false;
			form.reset();
			syncVehicleFromForm();
			slotMessage(t.pickDate);
			updateSummary();
			showStatus('');
		});
		box.appendChild(again);

		form.hidden = true;
		card.appendChild(box);
		box.focus();
		box.scrollIntoView({ behavior: 'smooth', block: 'center' });
	}

	/* ---------- Add to cart ---------- */
	var cartBtn = form.querySelector('.booking-form__cart');
	var lastSubmitter = null; // Fallback for browsers without SubmitEvent.submitter.
	form.querySelectorAll('button[type="submit"]').forEach(function (b) {
		b.addEventListener('click', function () { lastSubmitter = b; });
	});

	function setCartCount(n) {
		document.querySelectorAll('[data-cart-count]').forEach(function (badge) {
			badge.textContent = String(n);
			badge.hidden = !n;
		});
	}

	function addToCart() {
		var errors = validateChoice();
		if (errors.length) { showStatus(errors.join(' '), 'error'); return; }
		cartBtn.disabled = true;
		cartBtn.classList.add('is-loading');
		showStatus(t.adding, 'info');

		var data = new FormData(form);
		data.set('action', 'cs_cart_add');
		post(data).then(function (res) {
			if (res && res.success) {
				setCartCount(res.data.count);
				statusBox.textContent = '';
				statusBox.className = 'form-status form-status--success';
				statusBox.appendChild(document.createTextNode(res.data.message + ' '));
				var link = el('a', '', t.viewCart);
				link.href = res.data.cartUrl || cfg.cartUrl;
				statusBox.appendChild(link);
				// Ready for the next booking: clear the chosen times, keep vehicle, package and date.
				chosenTimes().forEach(function (box) { box.checked = false; });
				enforceDayLimit();
				updateSummary();
			} else {
				showStatus((res && res.data && res.data.message) || t.error, 'error');
				if (res && res.data && (res.data.code === 'slot_full' || res.data.code === 'day_full')) { loadSlots(); }
			}
		}).catch(function () {
			showStatus(t.error, 'error');
		}).then(function () {
			cartBtn.disabled = false;
			cartBtn.classList.remove('is-loading');
		});
	}

	form.addEventListener('submit', function (e) {
		e.preventDefault();
		var submitter = e.submitter || lastSubmitter;
		lastSubmitter = null;
		if (cartBtn && submitter === cartBtn) { addToCart(); return; }
		var errors = validate();
		if (errors.length) { showStatus(errors.join(' '), 'error'); return; }

		submitBtn.disabled = true;
		submitBtn.classList.add('is-loading');
		showStatus(t.sending, 'info');

		var data = new FormData(form);
		data.set('action', 'cs_book');

		var leaving = false;
		post(data).then(function (res) {
			if (res && res.success && res.data.redirect) {
				// Off to Stripe / PayPal; keep the button disabled.
				leaving = true;
				showStatus(t.redirecting, 'info');
				window.location.assign(res.data.redirect);
			} else if (res && res.success) {
				showStatus('');
				showSuccess(res.data);
			} else {
				showStatus((res && res.data && res.data.message) || t.error, 'error');
				if (res && res.data && (res.data.code === 'slot_full' || res.data.code === 'day_full')) { loadSlots(); }
			}
		}).catch(function () {
			showStatus(t.error, 'error');
		}).then(function () {
			if (leaving) { return; }
			submitBtn.disabled = false;
			submitBtn.classList.remove('is-loading');
		});
	});
})();

/**
 * Cart page: live time-slot availability in the edit forms, confirm before emptying the cart,
 * and a quick check of the checkout form. Every form also works without JavaScript.
 */
(function () {
	'use strict';

	var cart = document.querySelector('.cart');
	if (!cart) { return; }
	var cfg = window.csBooking || { i18n: {} };
	var t = cfg.i18n || {};

	function el(tag, className, text) {
		var node = document.createElement(tag);
		if (className) { node.className = className; }
		if (text !== undefined) { node.textContent = text; }
		return node;
	}

	function leftText(n) {
		return n < 1 ? t.full : (n === 1 ? t.oneLeft : n + ' ' + t.left);
	}

	// "Empty cart" asks first.
	cart.querySelectorAll('form[data-confirm]').forEach(function (f) {
		f.addEventListener('submit', function (e) {
			if (!window.confirm(f.getAttribute('data-confirm'))) { e.preventDefault(); }
		});
	});

	/* ---------- Edit forms: show only times that fit the chosen date and vehicle ---------- */
	cart.querySelectorAll('form.cart-edit').forEach(function (form) {
		var date = form.querySelector('input[name="cs_date"]');
		var vtype = form.querySelector('select[name="cs_vehicle_type"]');
		var box = form.querySelector('[data-cart-slots]');
		var details = form.closest('details');
		var requestId = 0;
		var loaded = false;

		// time => cars currently entered.
		function current() {
			var picks = {};
			box.querySelectorAll('input[data-time]').forEach(function (input) {
				var n = parseInt(input.value, 10) || 0;
				if (n > 0) { picks[input.getAttribute('data-time')] = n; }
			});
			return picks;
		}

		function message(text, isError) {
			box.textContent = '';
			box.appendChild(el('p', 'slots__msg' + (isError ? ' is-error' : ''), text));
		}

		function render(d, keep) {
			box.textContent = '';
			if (typeof d.dayLeft === 'number' && typeof d.dayLimit === 'number' && d.dayLeft > 0) {
				box.appendChild(el('p', 'slots__day', t.dayLeft.replace('%1$s', d.dayLeft).replace('%2$s', d.dayLimit)));
			}
			if (!d.slots || !d.slots.length) { box.appendChild(el('p', 'slots__msg is-error', t.noSlots)); return; }
			var grid = el('div', 'cart-slots__grid');
			d.slots.forEach(function (s) {
				var max = Math.max(0, Math.min(10, s.left));
				var label = el('label', 'cart-slot' + (max < 1 ? ' is-full' : ''));
				label.appendChild(el('span', 'cart-slot__time', s.label));
				var input = el('input');
				input.type = 'number';
				input.name = 'cs_qty[' + s.time + ']';
				input.min = '0';
				input.max = String(max);
				input.step = '1';
				input.inputMode = 'numeric';
				input.value = String(Math.min(keep[s.time] || 0, max));
				input.disabled = max < 1;
				input.setAttribute('data-time', s.time);
				input.setAttribute('aria-label', t.carsAtTime.replace('%s', s.label));
				label.appendChild(input);
				label.appendChild(el('small', 'cart-slot__left', leftText(max)));
				grid.appendChild(label);
			});
			box.appendChild(grid);
		}

		function load() {
			loaded = true;
			var keep = current();
			var id = ++requestId;
			if (!date.value) { message(t.pickDate); return; }
			box.setAttribute('aria-busy', 'true');

			var data = new FormData();
			data.append('action', 'cs_get_slots');
			data.append('nonce', cfg.slotsNonce);
			data.append('date', date.value);
			data.append('vehicle_type', vtype.value);
			fetch(cfg.ajaxUrl, { method: 'POST', body: data, credentials: 'same-origin' })
				.then(function (r) { return r.json().catch(function () { return null; }); })
				.then(function (res) {
					if (id !== requestId) { return; }
					box.removeAttribute('aria-busy');
					if (!res || !res.success) { message((res && res.data && res.data.message) || t.error, true); return; }
					render(res.data, keep);
				})
				.catch(function () {
					if (id === requestId) { box.removeAttribute('aria-busy'); message(t.error, true); }
				});
		}

		date.addEventListener('change', load);
		vtype.addEventListener('change', load);
		if (details) {
			details.addEventListener('toggle', function () { if (details.open && !loaded) { load(); } });
			if (details.open) { load(); }
		}

		form.addEventListener('submit', function (e) {
			var count = 0;
			box.querySelectorAll('input[data-time]').forEach(function (input) { count += parseInt(input.value, 10) || 0; });
			var status = form.querySelector('.form-status');
			if (!status) {
				status = el('div', 'form-status');
				status.setAttribute('role', 'alert');
				form.querySelector('.cart-edit__buttons').before(status);
			}
			if (!date.value || !count) {
				e.preventDefault();
				status.className = 'form-status form-status--error';
				status.textContent = !date.value ? t.needDate : t.needTime;
			}
		});
	});

	/* ---------- Checkout ---------- */
	var checkout = cart.querySelector('form.cart-checkout');
	if (!checkout) { return; }
	var payBtn = checkout.querySelector('button[type="submit"]');
	var status = checkout.querySelector('.form-status');

	function mark(field, bad) {
		field.classList.toggle('is-invalid', bad);
		field.setAttribute('aria-invalid', bad ? 'true' : 'false');
	}

	checkout.addEventListener('submit', function (e) {
		var errors = [];
		var name = checkout.querySelector('#cs-co-name');
		var phone = checkout.querySelector('#cs-co-phone');
		var email = checkout.querySelector('#cs-co-email');
		var digits = phone.value.replace(/\D/g, '').length;
		var badName = name.value.trim().length < 2;
		var badPhone = digits < 10 || digits > 15;
		var badEmail = !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email.value.trim());
		mark(name, badName);
		mark(phone, badPhone);
		mark(email, badEmail);
		if (badName) { errors.push(t.needName); }
		if (badPhone) { errors.push(t.needPhone); }
		if (badEmail) { errors.push(t.needEmail); }
		if (!checkout.querySelector('input[name="cs_pay_method"]:checked')) { errors.push(t.needPay); }

		if (errors.length) {
			e.preventDefault();
			status.className = 'form-status form-status--error';
			status.textContent = errors.join(' ');
			return;
		}
		// Let the form post; keep the button from being pressed twice.
		status.className = 'form-status form-status--info';
		status.textContent = t.redirecting;
		window.setTimeout(function () { payBtn.disabled = true; payBtn.classList.add('is-loading'); }, 0);
	});

	// Back from the payment page with the Back button: enable the form again.
	window.addEventListener('pageshow', function (e) {
		if (!e.persisted) { return; }
		payBtn.disabled = false;
		payBtn.classList.remove('is-loading');
		status.className = 'form-status';
		status.textContent = '';
	});
})();
