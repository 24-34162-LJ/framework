/*
 * FILE PURPOSE
 * File   : public/assets/js/driver.js
 * Feature: Driver role
 * Purpose: Driver pages: adds the phone's GPS to each step form, previews chosen photos, the
 *          receiver's signature pad, and locks the button while a step is being sent.
 */
(function () {
    "use strict";

    // GPS: ask once per page; filled into hidden lat/lng inputs of every driver form.
    var forms = document.querySelectorAll("form[data-driver-step]");
    if (forms.length && "geolocation" in navigator) {
        navigator.geolocation.getCurrentPosition(function (pos) {
            forms.forEach(function (form) {
                var lat = form.querySelector("input[name=lat]"), lng = form.querySelector("input[name=lng]");
                if (lat && lng) { lat.value = pos.coords.latitude.toFixed(7); lng.value = pos.coords.longitude.toFixed(7); }
            });
            var out = document.querySelector("[data-gps-text]");
            if (out) out.textContent = t("GPS :p0, :p1 (±:p2 m)", { p0: pos.coords.latitude.toFixed(4), p1: pos.coords.longitude.toFixed(4), p2: Math.round(pos.coords.accuracy) });
        }, function () {
            var out = document.querySelector("[data-gps-text]");
            if (out) out.textContent = t("Location is off. The step is still saved.");
        }, { enableHighAccuracy: true, timeout: 10000, maximumAge: 60000 });
    }

    // Steps that tell the client something (Start trip, I've arrived) wait 5 s with an Undo button,
    // so a tap in a pocket can be taken back before anything is sent.
    var UNDO_MS = 5000;
    function holdWithUndo(form, button) {
        var bar = document.createElement("div");
        bar.className = "undo-bar";
        bar.setAttribute("role", "status");
        var text = document.createElement("span");
        text.textContent = form.getAttribute("data-undo");
        var undo = document.createElement("button");
        undo.type = "button";
        undo.className = "btn btn-ghost undo-bar__btn";
        undo.textContent = t("Undo");
        bar.append(text, undo);
        if (button) button.hidden = true;
        form.appendChild(bar);
        undo.focus();
        var timer = setTimeout(function () {
            form.dataset.confirmed = "1";
            bar.remove();
            if (button) button.hidden = false;
            form.requestSubmit(button || undefined);
        }, UNDO_MS);
        undo.addEventListener("click", function () {
            clearTimeout(timer);
            bar.remove();
            if (button) { button.hidden = false; button.focus(); }
        });
    }

    // Lock the button while sending so a step is not recorded twice.
    forms.forEach(function (form) {
        form.addEventListener("submit", function (event) {
            if (form.dataset.sending) { event.preventDefault(); return; }
            if (form.hasAttribute("data-undo") && !form.dataset.confirmed) {
                event.preventDefault();
                if (!form.querySelector(".undo-bar")) holdWithUndo(form, event.submitter || form.querySelector("button[type=submit]"));
                return;
            }
            var pad = form.querySelector("canvas[data-signature]");
            if (pad && !pad.dataset.signed) {
                event.preventDefault();
                var err = form.querySelector("[data-signature-error]");
                if (err) { err.hidden = false; err.textContent = t("Ask the receiver to sign."); }
                pad.scrollIntoView({ block: "center" });
                return;
            }
            form.dataset.sending = "1";
            var button = event.submitter || form.querySelector("button[type=submit]");
            if (button) { button.disabled = true; button.dataset.label = button.textContent; button.lastChild.textContent = " " + t("Saving…"); }
        });
    });

    // Photo inputs: show the chosen photos as thumbnails (the input keeps all files; "add more" appends).
    document.querySelectorAll("[data-photo-picker]").forEach(function (picker) {
        var input = picker.querySelector("input[type=file]");
        var grid = picker.querySelector("[data-photo-grid]");
        var add = picker.querySelector(".photo-add");
        var max = parseInt(input.dataset.max || "6", 10);
        var store = new DataTransfer();
        input.addEventListener("change", function () {
            Array.prototype.forEach.call(input.files, function (file) {
                if (store.files.length < max && /^image\//.test(file.type)) store.items.add(file);
            });
            input.files = store.files;
            grid.querySelectorAll(".photo").forEach(function (el) { el.remove(); });
            Array.prototype.forEach.call(store.files, function (file, i) {
                var box = document.createElement("span");
                box.className = "photo";
                var img = document.createElement("img");
                img.alt = t("Photo :p0", { p0: i + 1 });
                img.src = URL.createObjectURL(file);
                box.appendChild(img);
                grid.insertBefore(box, add);
            });
            add.hidden = store.files.length >= max;
        });
    });

    // Signature pad: draw with a finger; saved as a PNG in the hidden "signature" input.
    document.querySelectorAll("canvas[data-signature]").forEach(function (canvas) {
        var hidden = document.getElementById(canvas.dataset.signature);
        var ctx = canvas.getContext("2d"), drawing = false, ratio = Math.max(window.devicePixelRatio || 1, 1);
        function size() {
            var r = canvas.getBoundingClientRect();
            canvas.width = r.width * ratio; canvas.height = r.height * ratio;
            ctx.setTransform(ratio, 0, 0, ratio, 0, 0);
            ctx.lineWidth = 2.4; ctx.lineCap = "round"; ctx.lineJoin = "round"; ctx.strokeStyle = "#1e2f4d";
            clear();
        }
        function clear() {
            ctx.save(); ctx.setTransform(1, 0, 0, 1, 0, 0); ctx.clearRect(0, 0, canvas.width, canvas.height); ctx.restore(); // transparent, so the "sign here" line shows
            delete canvas.dataset.signed; hidden.value = "";
        }
        function pos(e) { var r = canvas.getBoundingClientRect(); return [e.clientX - r.left, e.clientY - r.top]; }
        canvas.addEventListener("pointerdown", function (e) { drawing = true; var p = pos(e); ctx.beginPath(); ctx.moveTo(p[0], p[1]); canvas.setPointerCapture(e.pointerId); });
        canvas.addEventListener("pointermove", function (e) { if (!drawing) return; var p = pos(e); ctx.lineTo(p[0], p[1]); ctx.stroke(); canvas.dataset.signed = "1"; });
        function end() {
            if (!drawing) return; drawing = false;
            if (canvas.dataset.signed) {
                // Save on white (the pad itself is transparent).
                var out = document.createElement("canvas"); out.width = canvas.width; out.height = canvas.height;
                var octx = out.getContext("2d"); octx.fillStyle = "#fff"; octx.fillRect(0, 0, out.width, out.height); octx.drawImage(canvas, 0, 0);
                hidden.value = out.toDataURL("image/png");
                var err = document.querySelector("[data-signature-error]"); if (err) err.hidden = true;
            }
        }
        canvas.addEventListener("pointerup", end);
        canvas.addEventListener("pointercancel", end);
        var clearBtn = document.querySelector("[data-signature-clear='" + canvas.id + "']");
        if (clearBtn) clearBtn.addEventListener("click", clear);
        size();
    });
})();

// Notifications: opening a delivery from a notification marks that notification as read.
document.querySelectorAll('[data-read-url]').forEach((link) => link.addEventListener('click', () => {
  const token = document.querySelector('meta[name="csrf-token"]')?.content || '';
  fetch(link.dataset.readUrl, { method: 'POST', credentials: 'same-origin', keepalive: true, headers: { 'X-CSRF-TOKEN': token, Accept: 'application/json' } });
}));

// First sign-in: the driver details popup stays open until it is saved (Escape does not close it).
(function () {
  var dlg = document.querySelector('[data-onboard]');
  if (!dlg || typeof dlg.showModal !== 'function') return;
  dlg.addEventListener('cancel', function (e) { e.preventDefault(); });
  dlg.showModal();
  var first = dlg.querySelector('[aria-invalid="true"]') || dlg.querySelector('.input');
  if (first) first.focus();
})();
