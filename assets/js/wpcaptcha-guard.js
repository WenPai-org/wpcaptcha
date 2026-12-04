(function (w, d) {
  "use strict";

  var TS_URL = "https://challenges.cloudflare.com/turnstile/v0/api.js?render=explicit";
  var RC_URL = "https://www.recaptcha.net/recaptcha/api.js?render=explicit";
  var pending = {};

  function attr(el, k, fb) {
    var v = el.getAttribute(k);
    return v !== null && v !== "" ? v : (fb || "");
  }

  function loadScript(src) {
    if (!src) return Promise.reject(new Error("no_url"));
    if (pending[src]) return pending[src];
    pending[src] = new Promise(function (resolve, reject) {
      var cur = d.querySelector('script[src="' + src + '"]');
      if (cur && cur.getAttribute("data-wpc-ok") === "1") return resolve();
      var s = cur || d.createElement("script");
      if (!cur) { s.src = src; s.async = true; s.defer = true; }
      s.addEventListener("load", function () { s.setAttribute("data-wpc-ok", "1"); resolve(); }, { once: true });
      s.addEventListener("error", function () { delete pending[src]; reject(new Error("err")); }, { once: true });
      if (!cur) (d.head || d.documentElement).appendChild(s);
    });
    return pending[src];
  }

  function getSlot(box) {
    var slot = box.querySelector(".wpcaptcha-slot");
    if (!slot) {
      slot = d.createElement("div");
      slot.className = "wpcaptcha-slot";
      slot.setAttribute("aria-live", "polite");
      box.insertBefore(slot, box.firstChild);
    }
    return slot;
  }

  function setFbInput(box, val) {
    var inp = box.querySelector('input[name="wpcaptcha_fallback_used"]');
    if (!inp) {
      inp = d.createElement("input");
      inp.type = "hidden";
      inp.name = "wpcaptcha_fallback_used";
      box.appendChild(inp);
    }
    inp.value = val;
  }

  function mountWordYeah(box, slot) {
    var url = attr(box, "data-wordyeah-widget");
    var ep = attr(box, "data-wordyeah-endpoint");
    var fep = attr(box, "data-wordyeah-fallback-endpoint");
    var sk = attr(box, "data-wordyeah-sitekey");
    var ms = parseInt(attr(box, "data-timeout-ms", "3500"), 10) || 3500;

    slot.innerHTML = "";
    var host = d.createElement("div");
    host.className = "wpcaptcha-wy-host";
    host.setAttribute("data-wordyeah-challenge", "1");
    if (sk) host.setAttribute("data-sitekey", sk);
    if (ep) host.setAttribute("data-endpoint", ep);
    if (fep) host.setAttribute("data-fallback-endpoint", fep);
    host.setAttribute("data-timeout-ms", String(ms));
    slot.appendChild(host);

    var go = function () {
      if (w.wordyeahChallenge && typeof w.wordyeahChallenge.render === "function" && !host._wy) {
        host._wy = 1;
        w.wordyeahChallenge.render(host, { sitekey: sk, endpoint: ep, fallbackEndpoint: fep, timeoutMs: ms });
      }
    };
    if (w.wordyeahChallenge && typeof w.wordyeahChallenge.render === "function") return go();
    if (url) loadScript(url).then(go).catch(function () { box.setAttribute("data-wpcaptcha-state", "degraded"); });
  }

  function fallback(box, slot, primary, reason, t0) {
    if (box.getAttribute("data-wpcaptcha-fb") === "1") return;
    box.setAttribute("data-wpcaptcha-fb", "1");
    box.setAttribute("data-wpcaptcha-active", "wordyeah");
    box.classList.add("is-fallback");
    slot.innerHTML = "";
    setFbInput(box, "1");
    mountWordYeah(box, slot);
    box.dispatchEvent(new w.CustomEvent("wpcaptcha:fallback", {
      bubbles: true,
      detail: { primary: primary, fallback: attr(box, "data-fallback-engine", "wordyeah"), reason: reason || "timeout", elapsedMs: Date.now() - t0 }
    }));
  }

  function mountExternal(box, slot, primary) {
    var ms = parseInt(attr(box, "data-timeout-ms", "3500"), 10) || 3500;
    var t0 = Date.now(), done = false;
    var timer = w.setTimeout(function () { if (!done) { done = true; fallback(box, slot, primary, "timeout", t0); } }, ms);
    var ok = function () { if (done) return; done = true; w.clearTimeout(timer); box.setAttribute("data-wpcaptcha-active", primary); setFbInput(box, "0"); };
    var fail = function (r) { if (done) return; done = true; w.clearTimeout(timer); fallback(box, slot, primary, r, t0); };
    var isTs = primary === "turnstile";
    var sk = attr(box, isTs ? "data-turnstile-sitekey" : "data-recaptcha-sitekey");
    if (!sk) return fail("missing_sitekey");

    loadScript(isTs ? TS_URL : RC_URL).then(function () {
      if (done) return;
      if (isTs) {
        if (!w.turnstile || typeof w.turnstile.render !== "function") return fail("turnstile_unavailable");
        try { w.turnstile.render(slot, { sitekey: sk, "error-callback": function () { fail("turnstile_error"); } }); ok(); }
        catch (e) { fail("turnstile_render_error"); }
        return;
      }
      if (!w.grecaptcha || typeof w.grecaptcha.ready !== "function") return fail("recaptcha_unavailable");
      w.grecaptcha.ready(function () {
        if (done) return;
        try { w.grecaptcha.render(slot, { sitekey: sk }); ok(); } catch (e) { fail("recaptcha_render_error"); }
      });
    }).catch(function () { fail("script_error"); });
  }

  function mount(box) {
    if (!box || box.getAttribute("data-wpcaptcha-mounted") === "1") return;
    box.setAttribute("data-wpcaptcha-mounted", "1");
    var primary = attr(box, "data-primary-engine", "wordyeah").toLowerCase();
    var slot = getSlot(box);
    if (primary === "turnstile" || primary === "recaptcha") return mountExternal(box, slot, primary);
    box.setAttribute("data-wpcaptcha-active", "wordyeah");
    setFbInput(box, "0");
    mountWordYeah(box, slot);
  }

  function init(root) {
    var list = (root && root.querySelectorAll ? root : d).querySelectorAll(".wpcaptcha-box");
    for (var i = 0; i < list.length; i++) mount(list[i]);
  }

  w.WPCaptchaGuard = { init: init, mount: mount };
  if (d.readyState === "loading") d.addEventListener("DOMContentLoaded", function () { init(d); });
  else init(d);
  d.addEventListener("wpcf7mailsent", function () { init(d); });
})(window, document);
