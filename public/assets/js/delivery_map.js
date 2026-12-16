/*
 * FILE PURPOSE
 * File   : public/assets/js/delivery_map.js
 * Feature: Delivery map
 * Purpose: Shows Google's own map (keyless embed) with Google's route to the drop-off.
 *          Driver page: the route starts at the phone's position. While the trip is on the way and the
 *          page is on screen, the position is sent at most every 30 s, after moving 50 m or every 2 min;
 *          GPS stops while the page is hidden (battery).
 *          Office and client pages: the route starts at the truck's last reported position, checked
 *          every 30 seconds (less often while it does not move) through the shared LivePoll loop. Without a truck position the map shows the drop-off only.
 */
(function () {
  "use strict";

  var LIVE = ["in_transit", "arrived"];
  var EVERY = 30000;

  function metres(a, b) {
    var r = 6371000, toRad = Math.PI / 180;
    var dLat = (b.lat - a.lat) * toRad, dLng = (b.lng - a.lng) * toRad;
    var h = Math.sin(dLat / 2) * Math.sin(dLat / 2) +
      Math.cos(a.lat * toRad) * Math.cos(b.lat * toRad) * Math.sin(dLng / 2) * Math.sin(dLng / 2);
    return 2 * r * Math.asin(Math.sqrt(h));
  }

  function setup(box) {
    var state = JSON.parse(box.getAttribute("data-state") || "{}");
    var driver = box.getAttribute("data-mode") === "driver";
    var live = LIVE.indexOf(state.status) !== -1;
    var note = box.querySelector("[data-map-note]");
    var t = function (name) { return box.getAttribute("data-t-" + name) || ""; };
    var say = function (text) { if (note && text) { note.className = "dmap-note"; note.removeAttribute("title"); note.removeAttribute("aria-label"); note.textContent = text; } };
    var target = state.dest ? state.dest.lat + "," + state.dest.lng : box.getAttribute("data-address");
    if (!target) return;

    var canvas = box.querySelector(".dmap-canvas");
    var frame = document.createElement("iframe");
    frame.className = "dmap-frame";
    frame.title = canvas.getAttribute("aria-label") || "";
    frame.loading = "lazy";
    frame.referrerPolicy = "no-referrer-when-downgrade";
    frame.src = "https://maps.google.com/maps?q=" + encodeURIComponent(target) + "&z=14&output=embed";
    canvas.removeAttribute("role");
    canvas.appendChild(frame);

    // Redraw Google's route only after moving about 1 km, so the map doesn't keep reloading.
    var routedFrom = null;
    function routeFrom(point) {
      if (routedFrom && metres(routedFrom, point) < 1000) return;
      routedFrom = point;
      frame.src = "https://maps.google.com/maps?saddr=" + point.lat + "," + point.lng +
        "&daddr=" + encodeURIComponent(target) + "&output=embed";
    }

    if (driver) {
      // Battery: GPS runs only while this page is on screen and the trip is on the way. A position is
      // sent at most every 30 s, and only after moving 50 m or after 2 min (so a parked truck still
      // shows as alive). When the page comes back on screen the first fix is sent at once.
      var geo = window.__geo || navigator.geolocation;   // __geo: test stand-in
      var token = document.querySelector('meta[name="csrf-token"]');
      var MIN_GAP = EVERY, KEEPALIVE = 120000, MOVED = 50;
      var watchId = null, lastSent = 0, lastPoint = null, fresh = true, posts = 0, stopped = false;
      if (!geo) { if (live) say(t("no-gps")); return; }

      if (!live) {   // not on the way: one rough fix to draw the route, no tracking
        geo.getCurrentPosition(function (pos) {
          routeFrom({ lat: pos.coords.latitude, lng: pos.coords.longitude });
        }, function () {}, { enableHighAccuracy: false, maximumAge: 60000, timeout: 20000 });
        return;
      }

      var send = function (point) {
        lastSent = Date.now(); lastPoint = point; fresh = false; posts++;
        var body = new FormData();
        body.append("lat", point.lat);
        body.append("lng", point.lng);
        fetch(box.getAttribute("data-position-url"), {
          method: "POST", body: body, credentials: "same-origin",
          headers: { "X-CSRF-TOKEN": token ? token.content : "", "Accept": "application/json" }
        }).then(function (r) {
          // Signed out (or the page's form token expired): stop the GPS instead of posting for the rest of the trip.
          if (r.status === 401 || r.status === 419) { stopped = true; stopWatch(); say(t("signed-out")); }
        }).catch(function () {});
        // Small "Live" badge; the full sentence stays available to screen readers and on hover.
        if (note) { note.className = "dmap-note is-live"; note.textContent = t("live"); note.title = t("sharing"); note.setAttribute("aria-label", t("sharing")); }
      };

      var onFix = function (pos) {
        var point = { lat: pos.coords.latitude, lng: pos.coords.longitude };
        routeFrom(point);
        var since = Date.now() - lastSent;
        if (fresh || (since >= MIN_GAP && (!lastPoint || metres(lastPoint, point) >= MOVED || since >= KEEPALIVE))) send(point);
      };

      var startWatch = function () {
        if (watchId !== null || stopped) return;
        fresh = true;
        watchId = geo.watchPosition(onFix, function () { say(t("no-gps")); },
          { enableHighAccuracy: true, maximumAge: 10000, timeout: 20000 });
      };
      var stopWatch = function () {
        if (watchId === null) return;
        geo.clearWatch(watchId);
        watchId = null;
      };
      var onVisibility = function (state) { if (state === "hidden") stopWatch(); else startWatch(); };

      document.addEventListener("visibilitychange", function () { onVisibility(document.visibilityState); });
      onVisibility(document.visibilityState);
      window.__dmap = { onVisibility: onVisibility, get posts() { return posts; } };   // test hook
      return;
    }

    function show(data) {
      if (!data.truck) return;
      routeFrom(data.truck);
      if (data.truck.at) {
        say(t("updated").replace(":time", new Date(data.truck.at).toLocaleTimeString([], { hour: "numeric", minute: "2-digit" })));
      }
    }

    show(state);
    if (!live || !window.LivePoll) return;
    // Shared loop: every 30 s while the truck moves, slowing to every 2 min while it reports nothing new;
    // paused in a hidden tab and stopped when the page is left unused.
    var lastAt = state.truck && state.truck.at;
    window.LivePoll.start({
      url: box.getAttribute("data-feed-url"),
      every: EVERY,
      max: 120000,
      onData: function (data) {
        var at = data && data.truck && data.truck.at;
        if (!at || at === lastAt) return false;
        lastAt = at;
        show(data);
        return true;
      }
    });
  }

  function start() {
    document.querySelectorAll("[data-delivery-map]").forEach(setup);
  }

  if (document.readyState === "loading") document.addEventListener("DOMContentLoaded", start);
  else start();
})();
