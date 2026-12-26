(function (w, d) {
  "use strict";
  var TS_URL = "https://challenges.cloudflare.com/turnstile/v0/api.js?render=explicit";
  var RC_URL = "https://www.recaptcha.net/recaptcha/api.js?render=explicit";
  var BOX_SEL = ".wpcaptcha-box, .wpcaptcha-container";
  var ERR_SEL = ".woocommerce-NoticeGroup-checkout, .elementor-message-danger, .wpforms-error-container";
  var pending = {};

  function attr(el, k, fb) {
    var v = el && el.getAttribute ? el.getAttribute(k) : null;
    return v !== null && v !== "" ? v : (fb || "");
  }

  function loadScript(src) {
    if (!src) return Promise.reject(new Error("no_url"));
    if (pending[src]) return pending[src];
    pending[src] = new Promise(function (res, rej) {
      var cur = d.querySelector('script[src="' + src + '"]');
      if (cur && cur.getAttribute("data-wpc-ok") === "1") return res();
      var s = cur || d.createElement("script");
      if (!cur) { s.src = src; s.async = true; s.defer = true; }
      s.addEventListener("load", function () { s.setAttribute("data-wpc-ok", "1"); res(); }, { once: true });
      s.addEventListener("error", function () { delete pending[src]; rej(new Error("err")); }, { once: true });
      if (!cur) (d.head || d.documentElement).appendChild(s);
    });
    return pending[src];
  }

  function loadCascade(urls) {
    var list = urls.filter(Boolean);
    return list.length ? loadScript(list[0]).catch(function () { return loadCascade(list.slice(1)); }) : Promise.reject(new Error("no_url"));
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

  function setInput(box, name, val) {
    var inp = box.querySelector('input[name="' + name + '"]');
    if (!inp) { inp = d.createElement("input"); inp.type = "hidden"; inp.name = name; box.appendChild(inp); }
    inp.value = val;
  }

  function rcAct(box) {
    return attr(box, "data-action", "submit").replace(/[^A-Za-z0-9/_]/g, "_") || "submit";
  }

  function execV3(box, sk, ok, fail) {
    w.grecaptcha.execute(sk, { action: rcAct(box) }).then(function (tok) {
      if (!tok) return fail && fail("recaptcha_empty_token");
      setInput(box, "g-recaptcha-response", tok);
      if (ok) ok();
    }).catch(function () { if (fail) fail("recaptcha_execute_error"); });
  }

  function mountWordYeah(box, slot) {
    var urls = [attr(box, "data-wordyeah-widget", "https://captcha.wenpai.net/v1/public/widget.js"), attr(box, "data-wordyeah-fallback-widget"), attr(box, "data-wordyeah-local-widget")];
    var ep = attr(box, "data-wordyeah-endpoint"), fep = attr(box, "data-wordyeah-fallback-endpoint");
    var sk = attr(box, "data-wordyeah-sitekey") || (attr(box, "data-engine") === "wordyeah" ? attr(box, "data-sitekey") : "");
    var act = attr(box, "data-action"), ms = parseInt(attr(box, "data-timeout-ms", "3500"), 10) || 3500;
    var wlRaw = attr(box, "data-whitelabel").toLowerCase(), isWl = wlRaw === "true" || wlRaw === "1";
    var brand = attr(box, "data-brand");

    slot.innerHTML = "";
    var host = d.createElement("div");
    host.className = "wpcaptcha-wy-host";
    host.setAttribute("data-wordyeah-challenge", "1");
    host.setAttribute("data-input-name", "wordyeah_token");
    if (sk) host.setAttribute("data-sitekey", sk);
    if (ep) host.setAttribute("data-endpoint", ep);
    if (fep) host.setAttribute("data-fallback-endpoint", fep);
    if (act) host.setAttribute("data-action", act);
    if (isWl) host.setAttribute("data-whitelabel", "true");
    if (brand) host.setAttribute("data-brand", brand);
    host.setAttribute("data-timeout-ms", String(ms));
    slot.appendChild(host);
    box._wyHost = host;

    var go = function () {
      if (w.wordyeahChallenge && typeof w.wordyeahChallenge.render === "function" && !host._wy) {
        host._wy = 1;
        var opts = { sitekey: sk, endpoint: ep, fallbackEndpoint: fep, timeoutMs: ms, inputName: "wordyeah_token" };
        if (act) opts.action = act;
        if (isWl) opts.whitelabel = true;
        if (brand) opts.brand = brand;
        w.wordyeahChallenge.render(host, opts);
      }
    };
    if (w.wordyeahChallenge && typeof w.wordyeahChallenge.render === "function") return go();
    loadCascade(urls).then(go).catch(function () { box.setAttribute("data-wpcaptcha-state", "degraded"); });
  }

  function fallback(box, slot, primary, reason, t0) {
    var fb = attr(box, "data-fallback-engine", attr(box, "data-fallback", "wordyeah")).toLowerCase();
    if (fb === "none") {
      box.setAttribute("data-wpcaptcha-state", "error");
      box.dispatchEvent(new w.CustomEvent("wpcaptcha:error", { bubbles: true, detail: { primary: primary, reason: reason || "error" } }));
      return;
    }
    if (box.getAttribute("data-wpcaptcha-fb") === "1") return;
    box.setAttribute("data-wpcaptcha-fb", "1");
    box.setAttribute("data-wpcaptcha-active", "wordyeah");
    box.classList.add("is-fallback");
    slot.innerHTML = "";
    setInput(box, "wpcaptcha_fallback_used", "1");
    mountWordYeah(box, slot);
    box.dispatchEvent(new w.CustomEvent("wpcaptcha:fallback", { bubbles: true, detail: { primary: primary, fallback: fb, reason: reason || "timeout", elapsedMs: Date.now() - t0 } }));
  }

  function mountExternal(box, slot, primary) {
    var ms = parseInt(attr(box, "data-timeout-ms", "3500"), 10) || 3500;
    var t0 = Date.now(), done = false, isTs = primary === "turnstile";
    var timer = w.setTimeout(function () { if (!done) { done = true; fallback(box, slot, primary, "timeout", t0); } }, ms);
    var ok = function () { if (done) return; done = true; w.clearTimeout(timer); box.setAttribute("data-wpcaptcha-active", primary); setInput(box, "wpcaptcha_fallback_used", "0"); };
    var fail = function (r) { if (done) return; done = true; w.clearTimeout(timer); fallback(box, slot, primary, r, t0); };
    var sk = attr(box, isTs ? "data-turnstile-sitekey" : "data-recaptcha-sitekey") || attr(box, "data-sitekey");
    if (!sk) return fail("missing_sitekey");

    var mode = attr(box, "data-recaptcha-mode", "v3").toLowerCase();
    var rcBase = attr(box, "data-recaptcha-script-url", RC_URL).split("?")[0];
    var src = isTs ? TS_URL : (mode === "v2" ? rcBase + "?render=explicit" : rcBase + "?render=" + encodeURIComponent(sk));

    loadScript(src).then(function () {
      if (done) return;
      if (isTs) {
        if (!w.turnstile || typeof w.turnstile.render !== "function") return fail("turnstile_unavailable");
        slot.innerHTML = "";
        try {
          var o = { sitekey: sk, callback: ok, "before-interactive-callback": function () { w.clearTimeout(timer); }, "error-callback": function () { fail("turnstile_error"); }, "timeout-callback": function () { fail("turnstile_timeout"); }, "expired-callback": function () { try { if (w.turnstile && box._tsId != null) w.turnstile.reset(box._tsId); else fail("turnstile_expired"); } catch (e) { fail("turnstile_expired"); } } };
          var act = attr(box, "data-action");
          if (act) o.action = act;
          box._tsId = w.turnstile.render(slot, o);
        } catch (e) { fail("turnstile_render_error"); }
        return;
      }
      if (!w.grecaptcha || typeof w.grecaptcha.ready !== "function") return fail("recaptcha_unavailable");
      w.grecaptcha.ready(function () {
        if (done) return;
        if (mode === "v2") {
          slot.innerHTML = "";
          try {
            box._rcId = w.grecaptcha.render(slot, { sitekey: sk, callback: ok, "error-callback": function () { fail("recaptcha_error"); }, "expired-callback": function () { try { if (w.grecaptcha && box._rcId != null) w.grecaptcha.reset(box._rcId); } catch (e) {} } });
            w.clearTimeout(timer);
          } catch (e) { fail("recaptcha_render_error"); }
          return;
        }
        execV3(box, sk, ok, fail);
      });
    }).catch(function () { fail("script_error"); });
  }

  function mount(box) {
    if (!box || box.getAttribute("data-wpcaptcha-mounted") === "1") return;
    box.setAttribute("data-wpcaptcha-mounted", "1");
    var primary = attr(box, "data-primary-engine", attr(box, "data-engine", "wordyeah")).toLowerCase();
    var slot = getSlot(box);
    if (primary === "turnstile" || primary === "recaptcha") return mountExternal(box, slot, primary);
    box.setAttribute("data-wpcaptcha-active", "wordyeah");
    setInput(box, "wpcaptcha_fallback_used", "0");
    mountWordYeah(box, slot);
  }

  function resetBox(box) {
    if (!box || box.getAttribute("data-wpcaptcha-mounted") !== "1") return mount(box);
    var active = attr(box, "data-wpcaptcha-active", attr(box, "data-primary-engine", "wordyeah")).toLowerCase();
    if (active === "turnstile" && w.turnstile && box._tsId != null) { try { w.turnstile.reset(box._tsId); } catch (e) {} return; }
    if (active === "recaptcha" && w.grecaptcha) {
      if (attr(box, "data-recaptcha-mode", "v3").toLowerCase() === "v2" && box._rcId != null) { try { w.grecaptcha.reset(box._rcId); } catch (e) {} return; }
      var sk = attr(box, "data-recaptcha-sitekey") || attr(box, "data-sitekey");
      if (sk && typeof w.grecaptcha.execute === "function") execV3(box, sk);
      return;
    }
    if (box._wyHost && w.wordyeahChallenge && typeof w.wordyeahChallenge.reset === "function") { try { w.wordyeahChallenge.reset(box._wyHost); return; } catch (e) {} }
    mountWordYeah(box, getSlot(box));
  }

  function boxes(root) {
    if (root && root.matches && root.matches(BOX_SEL)) return [root];
    return (root && root.querySelectorAll ? root : d).querySelectorAll(BOX_SEL);
  }

  function init(root) { var l = boxes(root); for (var i = 0; i < l.length; i++) mount(l[i]); }
  function reset(root) { var l = boxes(root); for (var i = 0; i < l.length; i++) resetBox(l[i]); }

  function bind() {
    ["wpcf7invalid", "wpcf7mailsent", "wpcf7spam", "wpcf7mailfailed", "wpcf7reset", "wpformsAjaxSubmitCompleted", "wpformsAjaxSubmitFailed", "wpformsAjaxSubmitActionRequired", "checkout_error", "elementor/forms/error", "wpcaptcha:reset"].forEach(function (ev) {
      d.addEventListener(ev, function (e) {
        var t = e && e.target;
        if (t && t.nodeType === 1) reset(t);
        else if (ev === "checkout_error") reset(d);
      });
    });
    d.addEventListener("submit_success", function (e) {
      var t = e && e.target;
      if (t && t.nodeType === 1 && t.matches && t.matches(".elementor-form, form.elementor-form")) reset(t);
    });
    ["updated_checkout", "update_order_review", "elementor/popup/show"].forEach(function (ev) {
      d.addEventListener(ev, function () { init(d); reset(d); });
    });
    if (typeof w.MutationObserver === "function" && d.body) {
      new w.MutationObserver(function (ms) {
        ms.forEach(function (m) {
          for (var i = 0; i < m.addedNodes.length; i++) {
            var el = m.addedNodes[i];
            if (!el || el.nodeType !== 1) continue;
            if ((el.matches && el.matches(BOX_SEL)) || (el.querySelector && el.querySelector(BOX_SEL))) init(el);
            if ((el.matches && el.matches(ERR_SEL)) || (el.querySelector && el.querySelector(ERR_SEL))) reset(el.closest ? (el.closest("form") || d) : d);
          }
        });
      }).observe(d.body, { childList: true, subtree: true });
    }
  }

  w.WPCaptchaGuard = { init: init, mount: mount, reset: reset };
  var boot = function () { init(d); bind(); };
  if (d.readyState === "loading") d.addEventListener("DOMContentLoaded", boot);
  else boot();
})(window, document);
