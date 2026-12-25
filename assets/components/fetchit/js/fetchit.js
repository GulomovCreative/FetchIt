(function() {
	// \0@oxc-project+runtime@0.162.0/helpers/esm/typeof.js
	function _typeof(o) {
		"@babel/helpers - typeof";
		return _typeof = "function" == typeof Symbol && "symbol" == typeof Symbol.iterator ? function(o) {
			return typeof o;
		} : function(o) {
			return o && "function" == typeof Symbol && o.constructor === Symbol && o !== Symbol.prototype ? "symbol" : typeof o;
		}, _typeof(o);
	}
	// \0@oxc-project+runtime@0.162.0/helpers/esm/toPrimitive.js
	function toPrimitive(t, e) {
		if ("object" != _typeof(t) || !t) return t;
		var r;
		if ("undefined" != typeof Symbol && void 0 !== (r = t[Symbol.toPrimitive])) {
			var i = r.call(t, e || "default");
			if ("object" != _typeof(i)) return i;
			throw new TypeError("@@toPrimitive must return a primitive value.");
		}
		return ("string" === e ? String : Number)(t);
	}
	// \0@oxc-project+runtime@0.162.0/helpers/esm/toPropertyKey.js
	function toPropertyKey(t) {
		var i = toPrimitive(t, "string");
		return "symbol" == _typeof(i) ? i : i + "";
	}
	// \0@oxc-project+runtime@0.162.0/helpers/esm/defineProperty.js
	function _defineProperty(e, r, t) {
		return (r = toPropertyKey(r)) in e ? Object.defineProperty(e, r, {
			value: t,
			enumerable: !0,
			configurable: !0,
			writable: !0
		}) : e[r] = t, e;
	}
	// src/captcha.ts
	var CaptchaError = class extends Error {
		constructor(..._args) {
			super(..._args);
			_defineProperty(this, "name", "CaptchaError");
		}
	};
	const captchaFields = [
		"cf-turnstile-response",
		"g-recaptcha-response",
		"smart-token",
		"h-captcha-response"
	];
	const RECAPTCHA_ACTION = "fetchit";
	const SCRIPT_WAIT = 1e4;
	const ANSWER_WAIT = 3e4;
	const CHALLENGE_WAIT = 18e4;
	/**
	* Wait until read() gives something, such as the global of the provider's
	* script, checking every 100 ms; undefined after `ms`. What read() throws
	* ends the wait, and so does null: a destroyed captcha waits for nothing.
	*/
	async function waitFor(read, ms = SCRIPT_WAIT) {
		for (let waited = 0;; waited += 100) {
			const value = read();
			if (value !== void 0 || waited >= ms) return value;
			await new Promise((resolve) => setTimeout(resolve, 100));
		}
	}
	function withTimeout(promise, ms, what) {
		let timer;
		const timeout = new Promise((_, reject) => {
			timer = setTimeout(() => reject(new CaptchaError(`FetchIt: ${what} gave no answer in ${ms / 1e3} s`)), ms);
		});
		return Promise.race([promise, timeout]).finally(() => clearTimeout(timer));
	}
	function notLoaded(provider, host) {
		return new CaptchaError(`FetchIt: the script of ${provider} did not load; is ${host} blocked?`);
	}
	function removed() {
		return new CaptchaError("FetchIt: the form was removed");
	}
	function safely(action) {
		try {
			action();
		} catch (error) {
			console.error(error);
		}
	}
	/**
	* The block for the widget: before the first submit button, or at the end
	* of the form.
	*/
	function container(form) {
		const element = document.createElement("div");
		element.className = "fetchit-captcha";
		const submit = form.querySelector("[type=\"submit\"]");
		if (submit) submit.before(element);
		else form.append(element);
		return element;
	}
	/**
	* Cloudflare Turnstile: a widget in the form, rendered as soon as its script
	* is there (or at the first submission, if the script came late).
	*/
	function turnstile(form, siteKey) {
		let widget;
		let failure;
		let gone = false;
		let box;
		const render = (api) => {
			var _widget, _box;
			(_widget = widget) !== null && _widget !== void 0 || (widget = api.render((_box = box) !== null && _box !== void 0 ? _box : box = container(form), {
				sitekey: siteKey,
				callback: () => {
					failure = void 0;
				},
				"error-callback": (code) => {
					failure = String(code);
					console.error(`FetchIt: Turnstile error ${code}`);
				}
			}));
			return widget;
		};
		waitFor(() => gone ? null : window.turnstile).then((api) => api && render(api)).catch((error) => console.error(error));
		return {
			async answer(formData) {
				const api = await waitFor(() => gone ? null : window.turnstile);
				if (gone) throw removed();
				if (!api) throw notLoaded("Turnstile", "challenges.cloudflare.com");
				const id = render(api);
				const response = await waitFor(() => {
					if (gone) throw removed();
					const current = api.getResponse(id);
					if (current) return current;
					if (failure !== void 0) throw new CaptchaError(`FetchIt: Turnstile failed with error ${failure}`);
				}, ANSWER_WAIT);
				if (!response) throw new CaptchaError(`FetchIt: Turnstile gave no answer in ${ANSWER_WAIT / 1e3} s`);
				formData.set("cf-turnstile-response", response);
			},
			reset() {
				if (widget !== void 0) {
					const id = widget;
					safely(() => {
						var _window$turnstile;
						return (_window$turnstile = window.turnstile) === null || _window$turnstile === void 0 ? void 0 : _window$turnstile.reset(id);
					});
				}
			},
			destroy() {
				gone = true;
				if (widget !== void 0) {
					const id = widget;
					widget = void 0;
					safely(() => {
						var _window$turnstile2, _window$turnstile2$re;
						return (_window$turnstile2 = window.turnstile) === null || _window$turnstile2 === void 0 || (_window$turnstile2$re = _window$turnstile2.remove) === null || _window$turnstile2$re === void 0 ? void 0 : _window$turnstile2$re.call(_window$turnstile2, id);
					});
				}
				box === null || box === void 0 || box.remove();
				box = void 0;
			}
		};
	}
	/**
	* Google reCAPTCHA v3: no widget; a fresh answer is asked for each
	* submission.
	*/
	function recaptcha(siteKey) {
		return {
			async answer(formData) {
				const api = await waitFor(() => {
					var _window$grecaptcha;
					return ((_window$grecaptcha = window.grecaptcha) === null || _window$grecaptcha === void 0 ? void 0 : _window$grecaptcha.execute) ? window.grecaptcha : void 0;
				});
				const execute = api === null || api === void 0 ? void 0 : api.execute;
				if (!api || !execute) throw notLoaded("reCAPTCHA", "www.google.com");
				await withTimeout(new Promise((resolve) => api.ready ? api.ready(resolve) : resolve()), SCRIPT_WAIT, "reCAPTCHA");
				const token = await withTimeout(execute(siteKey, { action: RECAPTCHA_ACTION }), ANSWER_WAIT, "reCAPTCHA").catch((error) => {
					throw error instanceof CaptchaError ? error : new CaptchaError(`FetchIt: reCAPTCHA failed: ${String(error)}`);
				});
				formData.set("g-recaptcha-response", token);
			},
			reset() {},
			destroy() {}
		};
	}
	/**
	* Yandex SmartCaptcha, invisible: executed on submission, it shows a puzzle
	* only when it has doubts.
	*/
	function smartcaptcha(form, siteKey) {
		let widget;
		let pending;
		let gone = false;
		let box;
		const settle = (token, error) => {
			const waiting = pending;
			pending = void 0;
			if (error) waiting === null || waiting === void 0 || waiting.reject(error);
			else if (token) waiting === null || waiting === void 0 || waiting.resolve(token);
		};
		const render = (api) => {
			if (widget === void 0) {
				var _box2, _api$subscribe, _api$subscribe2, _api$subscribe3;
				const id = api.render((_box2 = box) !== null && _box2 !== void 0 ? _box2 : box = container(form), {
					sitekey: siteKey,
					invisible: true,
					callback: (token) => settle(token)
				});
				widget = id;
				(_api$subscribe = api.subscribe) === null || _api$subscribe === void 0 || _api$subscribe.call(api, id, "challenge-hidden", () => setTimeout(() => {
					if (!api.getResponse(id)) settle(void 0, new CaptchaError("FetchIt: the check of SmartCaptcha was closed"));
				}, 1e3));
				(_api$subscribe2 = api.subscribe) === null || _api$subscribe2 === void 0 || _api$subscribe2.call(api, id, "network-error", () => settle(void 0, new CaptchaError("FetchIt: SmartCaptcha could not reach its server")));
				(_api$subscribe3 = api.subscribe) === null || _api$subscribe3 === void 0 || _api$subscribe3.call(api, id, "javascript-error", (error) => settle(void 0, new CaptchaError(`FetchIt: SmartCaptcha failed: ${JSON.stringify(error)}`)));
			}
			return widget;
		};
		waitFor(() => gone ? null : window.smartCaptcha).then((api) => api && render(api)).catch((error) => console.error(error));
		return {
			async answer(formData) {
				const api = await waitFor(() => gone ? null : window.smartCaptcha);
				if (gone) throw removed();
				if (!api) throw notLoaded("SmartCaptcha", "smartcaptcha.yandexcloud.net");
				const id = render(api);
				const token = api.getResponse(id) || await withTimeout(new Promise((resolve, reject) => {
					pending = {
						resolve,
						reject
					};
					api.execute(id);
				}), CHALLENGE_WAIT, "SmartCaptcha");
				formData.set("smart-token", token);
			},
			reset() {
				pending = void 0;
				if (widget !== void 0) {
					const id = widget;
					safely(() => {
						var _window$smartCaptcha;
						return (_window$smartCaptcha = window.smartCaptcha) === null || _window$smartCaptcha === void 0 ? void 0 : _window$smartCaptcha.reset(id);
					});
				}
			},
			destroy() {
				gone = true;
				settle(void 0, removed());
				if (widget !== void 0) {
					const id = widget;
					widget = void 0;
					safely(() => {
						var _window$smartCaptcha2, _window$smartCaptcha3;
						return (_window$smartCaptcha2 = window.smartCaptcha) === null || _window$smartCaptcha2 === void 0 || (_window$smartCaptcha3 = _window$smartCaptcha2.destroy) === null || _window$smartCaptcha3 === void 0 ? void 0 : _window$smartCaptcha3.call(_window$smartCaptcha2, id);
					});
				}
				box === null || box === void 0 || box.remove();
				box = void 0;
			}
		};
	}
	/**
	* hCaptcha: a widget in the form, like Turnstile's. When the visitor did not
	* tick it, the submission starts the check, with a puzzle if it needs one.
	*/
	function hcaptcha(form, siteKey) {
		let widget;
		let cancel;
		let gone = false;
		let box;
		const load = async () => {
			const api = await waitFor(() => gone ? null : window.hcaptcha);
			await new Promise((resolve) => setTimeout(resolve, 10));
			return gone ? null : api;
		};
		const render = (api) => {
			var _widget2, _box3;
			return (_widget2 = widget) !== null && _widget2 !== void 0 ? _widget2 : widget = api.render((_box3 = box) !== null && _box3 !== void 0 ? _box3 : box = container(form), { sitekey: siteKey });
		};
		load().then((api) => api && render(api)).catch((error) => console.error(error));
		const drop = () => {
			if (widget !== void 0) {
				const id = widget;
				widget = void 0;
				safely(() => {
					var _window$hcaptcha, _window$hcaptcha$remo;
					return (_window$hcaptcha = window.hcaptcha) === null || _window$hcaptcha === void 0 || (_window$hcaptcha$remo = _window$hcaptcha.remove) === null || _window$hcaptcha$remo === void 0 ? void 0 : _window$hcaptcha$remo.call(_window$hcaptcha, id);
				});
			}
			box === null || box === void 0 || box.remove();
			box = void 0;
		};
		return {
			async answer(formData) {
				const api = await load();
				if (gone) throw removed();
				if (!api) throw notLoaded("hCaptcha", "js.hcaptcha.com");
				const id = render(api);
				if (id === void 0) throw new CaptchaError("FetchIt: hCaptcha rendered no widget; is the site key right?");
				const token = api.getResponse(id) || await withTimeout(new Promise((resolve, reject) => {
					cancel = reject;
					api.execute(id, { async: true }).then(({ response }) => resolve(response), (error) => {
						if (error === "challenge-error") drop();
						reject(new CaptchaError(`FetchIt: hCaptcha failed: ${String(error)}`));
					});
				}), CHALLENGE_WAIT, "hCaptcha");
				formData.set("h-captcha-response", token);
			},
			reset() {
				if (widget !== void 0) {
					const id = widget;
					safely(() => {
						var _window$hcaptcha2;
						return (_window$hcaptcha2 = window.hcaptcha) === null || _window$hcaptcha2 === void 0 ? void 0 : _window$hcaptcha2.reset(id);
					});
				}
			},
			destroy() {
				gone = true;
				cancel === null || cancel === void 0 || cancel(removed());
				drop();
			}
		};
	}
	function createCaptcha(form, config) {
		switch (config === null || config === void 0 ? void 0 : config.provider) {
			case "turnstile": return turnstile(form, config.siteKey);
			case "recaptcha": return recaptcha(config.siteKey);
			case "smartcaptcha": return smartcaptcha(form, config.siteKey);
			case "hcaptcha": return hcaptcha(form, config.siteKey);
			default: return null;
		}
	}
	// src/text.ts
	/**
	* Drop anything tag-like between < and >: messages are shown as text.
	* Entities such as &amp; are left as they are.
	*/
	function stripTags(value = "") {
		return value.replace(/(<([^>]+)>)/gi, "");
	}
	// src/notifier.ts
	var _document$currentScri;
	const STYLE_ID = "fetchit-toasts-style";
	const MAX_TOASTS = 3;
	const DEFAULT_DURATION = 6e3;
	const MAX_DELAY = 2 ** 31 - 1;
	const nonce = ((_document$currentScri = document.currentScript) === null || _document$currentScri === void 0 ? void 0 : _document$currentScri.nonce) || void 0;
	const CSS = `
.fetchit-toasts {
  position: fixed; z-index: 2147483000; inset-block-end: 1rem; inset-inline-end: 1rem;
  display: flex; flex-direction: column; gap: .5rem;
  width: max-content; max-width: min(24rem, calc(100vw - 2rem)); pointer-events: none;
}
.fetchit-toast {
  display: flex; align-items: flex-start; gap: .75rem; margin: 0; padding: .75rem 1rem; border-radius: .5rem;
  color: var(--fetchit-toast-success-text, #016630); background: var(--fetchit-toast-success-bg, #dcfce7);
  border: 1px solid var(--fetchit-toast-success-border, #b9f8cf);
  box-shadow: 0 .25rem .75rem rgb(0 0 0 / .08); line-height: 1.4; pointer-events: auto;
  animation: fetchit-toast-in .2s ease-out;
}
.fetchit-toast:where([data-type="error"]) {
  color: var(--fetchit-toast-error-text, #9f0712); background: var(--fetchit-toast-error-bg, #ffe2e2);
  border-color: var(--fetchit-toast-error-border, #ffc9c9);
}
@supports (color: oklch(0% 0 0)) {
  .fetchit-toast {
    color: var(--fetchit-toast-success-text, oklch(44.8% 0.119 151.328));
    background: var(--fetchit-toast-success-bg, oklch(96.2% 0.044 156.743));
    border-color: var(--fetchit-toast-success-border, oklch(92.5% 0.084 155.995));
  }
  .fetchit-toast:where([data-type="error"]) {
    color: var(--fetchit-toast-error-text, oklch(44.4% 0.177 26.899));
    background: var(--fetchit-toast-error-bg, oklch(93.6% 0.032 17.717));
    border-color: var(--fetchit-toast-error-border, oklch(88.5% 0.062 18.334));
  }
}
.fetchit-toast__text { flex: 1; overflow-wrap: anywhere; }
.fetchit-toast__close {
  flex: none; margin: 0; padding: 0 .25rem; border: 0; border-radius: .25rem; background: none; box-shadow: none;
  color: inherit; font: inherit; font-size: 1.25rem; line-height: 1; cursor: pointer; opacity: .85;
}
.fetchit-toast__close:where(:hover, :focus-visible) { opacity: 1; outline: 2px solid currentColor; outline-offset: 2px; }
@keyframes fetchit-toast-in { from { opacity: 0; transform: translateY(.5rem); } }
@media (prefers-reduced-motion: reduce) { .fetchit-toast { animation: none; } }
@media (max-width: 30rem) { .fetchit-toasts { inset-inline: 1rem; width: auto; max-width: none; } }
`;
	let warned = false;
	let origin = null;
	function addStyles() {
		var _document$head;
		if (document.getElementById(STYLE_ID)) return;
		const style = document.createElement("style");
		style.id = STYLE_ID;
		if (nonce) style.nonce = nonce;
		style.textContent = CSS;
		((_document$head = document.head) !== null && _document$head !== void 0 ? _document$head : document.documentElement).prepend(style);
		if (!style.sheet && !warned) {
			warned = true;
			console.warn("FetchIt: the styles of the notifier were blocked, probably by a Content-Security-Policy (style-src). Give the FetchIt script a nonce, or style .fetchit-toast yourself.");
		}
	}
	/**
	* An element the stylesheet cannot hide from sight but keeps for screen
	* readers; styled through the DOM, which a Content-Security-Policy allows.
	*/
	function visuallyHidden(element) {
		Object.assign(element.style, {
			position: "absolute",
			width: "1px",
			height: "1px",
			margin: "-1px",
			padding: "0",
			overflow: "hidden",
			clip: "rect(0 0 0 0)",
			whiteSpace: "nowrap",
			border: "0"
		});
	}
	function regions() {
		var _document$body;
		const parent = (_document$body = document.body) !== null && _document$body !== void 0 ? _document$body : document.documentElement;
		let toasts = document.querySelector(".fetchit-toasts");
		if (!toasts) {
			toasts = document.createElement("div");
			toasts.className = "fetchit-toasts";
			parent.append(toasts);
		}
		const live = (role) => {
			let region = document.querySelector(`.fetchit-toasts-live[role="${role}"]`);
			if (!region) {
				region = document.createElement("div");
				region.className = "fetchit-toasts-live";
				region.setAttribute("role", role);
				visuallyHidden(region);
				parent.append(region);
			}
			return region;
		};
		return {
			toasts,
			polite: live("status"),
			assertive: live("alert")
		};
	}
	/**
	* Say a message in a live region. The region is emptied first and filled a
	* moment later, so a region added just now, or the same message twice, is
	* still announced.
	*/
	function announce(region, message) {
		region.textContent = "";
		setTimeout(() => {
			region.textContent = message;
		}, 100);
	}
	function duration(value) {
		if (value === void 0) return DEFAULT_DURATION;
		if (value === 0 || value === 1e400) return 0;
		if (Number.isFinite(value) && value > 0) return Math.min(value, MAX_DELAY);
		console.warn(`FetchIt: createNotifier() got duration ${value}; using ${DEFAULT_DURATION}`);
		return DEFAULT_DURATION;
	}
	function focusable(element) {
		return element instanceof HTMLElement && element.isConnected && !element.hasAttribute("disabled");
	}
	/**
	* A toast that closes by itself after `delay` (0: never), or with its
	* button. The countdown stops while the pointer or the focus is on it and
	* starts over when both have left. When a toast with the focus goes, the
	* focus moves to the next toast, or back to where it came from.
	*/
	function show(type, message, closeLabel, delay) {
		const content = stripTags(message == null ? "" : String(message)).trim();
		if (content === "") return;
		addStyles();
		const { toasts, polite, assertive } = regions();
		const toast = document.createElement("div");
		toast.className = "fetchit-toast";
		toast.dataset.type = type;
		const text = document.createElement("div");
		text.className = "fetchit-toast__text";
		text.textContent = content;
		const close = document.createElement("button");
		close.type = "button";
		close.className = "fetchit-toast__close";
		close.setAttribute("aria-label", closeLabel);
		close.textContent = "×";
		let timer;
		let hovered = false;
		let focused = false;
		const remove = () => {
			clearTimeout(timer);
			if (toast.contains(document.activeElement)) {
				var _others$find;
				const others = Array.from(toasts.querySelectorAll(".fetchit-toast__close")).filter((button) => !toast.contains(button));
				const next = (_others$find = others.find((button) => toast.compareDocumentPosition(button) & Node.DOCUMENT_POSITION_FOLLOWING)) !== null && _others$find !== void 0 ? _others$find : others.at(-1);
				if (next) next.focus();
				else if (focusable(origin)) origin.focus();
				else {
					var _document$activeEleme;
					(_document$activeEleme = document.activeElement) === null || _document$activeEleme === void 0 || _document$activeEleme.blur();
				}
			}
			toast.remove();
		};
		const start = () => {
			clearTimeout(timer);
			if (delay > 0 && !hovered && !focused) timer = setTimeout(remove, delay);
		};
		const stop = () => clearTimeout(timer);
		close.addEventListener("click", remove);
		toast.addEventListener("mouseenter", () => {
			hovered = true;
			stop();
		});
		toast.addEventListener("mouseleave", () => {
			hovered = false;
			start();
		});
		toast.addEventListener("focusin", (event) => {
			const from = event.relatedTarget;
			if (!from || !toasts.contains(from)) origin = from;
			focused = true;
			stop();
		});
		toast.addEventListener("focusout", (event) => {
			if (!toast.contains(event.relatedTarget)) {
				focused = false;
				start();
			}
		});
		toast.append(text, close);
		toasts.append(toast);
		for (const old of Array.from(toasts.children)) {
			if (toasts.children.length <= MAX_TOASTS) break;
			if (!old.contains(document.activeElement)) old.remove();
		}
		announce(type === "error" ? assertive : polite, content);
		start();
	}
	function createNotifier(options = {}) {
		const closeLabel = options.closeLabel || "Close";
		const delay = duration(options.duration);
		if (document.body) regions();
		return {
			success(message) {
				show("success", message, closeLabel, delay);
			},
			error(message) {
				show("error", message, closeLabel, delay);
			}
		};
	}
	// src/pow.ts
	const K = new Uint32Array([
		0x428a2f98,
		0x71374491,
		0xb5c0fbcf,
		0xe9b5dba5,
		961987163,
		0x59f111f1,
		0x923f82a4,
		0xab1c5ed5,
		0xd807aa98,
		310598401,
		607225278,
		0x550c7dc3,
		0x72be5d74,
		0x80deb1fe,
		0x9bdc06a7,
		0xc19bf174,
		0xe49b69c1,
		0xefbe4786,
		0xfc19dc6,
		604807628,
		770255983,
		0x4a7484aa,
		0x5cb0a9dc,
		0x76f988da,
		0x983e5152,
		0xa831c66d,
		0xb00327c8,
		0xbf597fc7,
		0xc6e00bf3,
		0xd5a79147,
		0x6ca6351,
		338241895,
		666307205,
		773529912,
		0x4d2c6dfc,
		0x53380d13,
		0x650a7354,
		0x766a0abb,
		0x81c2c92e,
		0x92722c85,
		0xa2bfe8a1,
		0xa81a664b,
		0xc24b8b70,
		0xc76c51a3,
		0xd192e819,
		0xd6990624,
		0xf40e3585,
		275423344,
		430227734,
		506948616,
		659060556,
		883997877,
		958139571,
		0x4ed8aa4a,
		0x5b9cca4f,
		0x682e6ff3,
		0x748f82ee,
		0x78a5636f,
		0x84c87814,
		0x8cc70208,
		0x90befffa,
		0xa4506ceb,
		0xbef9a3f7,
		0xc67178f2
	]);
	const encoder = new TextEncoder();
	const rotr = (x, n) => x >>> n | x << 32 - n;
	/**
	* The SHA-256 of a string (UTF-8) as eight 32-bit words.
	*/
	function sha256(input) {
		const bytes = encoder.encode(input);
		const blocks = Math.ceil((bytes.length + 9) / 64);
		const words = new Uint32Array(blocks * 16);
		for (let i = 0; i < bytes.length; i++) words[i >> 2] |= bytes[i] << 24 - i % 4 * 8;
		words[bytes.length >> 2] |= 128 << 24 - bytes.length % 4 * 8;
		words[words.length - 1] = bytes.length * 8;
		const hash = new Uint32Array([
			0x6a09e667,
			0xbb67ae85,
			0x3c6ef372,
			0xa54ff53a,
			0x510e527f,
			0x9b05688c,
			528734635,
			0x5be0cd19
		]);
		const w = /* @__PURE__ */ new Uint32Array(64);
		for (let block = 0; block < blocks; block++) {
			for (let t = 0; t < 16; t++) w[t] = words[block * 16 + t];
			for (let t = 16; t < 64; t++) {
				const x = w[t - 15];
				const y = w[t - 2];
				const s0 = rotr(x, 7) ^ rotr(x, 18) ^ x >>> 3;
				const s1 = rotr(y, 17) ^ rotr(y, 19) ^ y >>> 10;
				w[t] = w[t - 16] + s0 + w[t - 7] + s1 | 0;
			}
			let a = hash[0], b = hash[1], c = hash[2], d = hash[3];
			let e = hash[4], f = hash[5], g = hash[6], h = hash[7];
			for (let t = 0; t < 64; t++) {
				const t1 = h + (rotr(e, 6) ^ rotr(e, 11) ^ rotr(e, 25)) + (e & f ^ ~e & g) + K[t] + w[t] | 0;
				const t2 = (rotr(a, 2) ^ rotr(a, 13) ^ rotr(a, 22)) + (a & b ^ a & c ^ b & c) | 0;
				h = g;
				g = f;
				f = e;
				e = d + t1 | 0;
				d = c;
				c = b;
				b = a;
				a = t1 + t2 | 0;
			}
			hash[0] = hash[0] + a;
			hash[1] = hash[1] + b;
			hash[2] = hash[2] + c;
			hash[3] = hash[3] + d;
			hash[4] = hash[4] + e;
			hash[5] = hash[5] + f;
			hash[6] = hash[6] + g;
			hash[7] = hash[7] + h;
		}
		return hash;
	}
	/**
	* The leading zero bits of a hash.
	*/
	function zeroBits(hash) {
		let bits = 0;
		for (const word of hash) {
			if (word === 0) {
				bits += 32;
				continue;
			}
			return bits + Math.clz32(word);
		}
		return bits;
	}
	/**
	* Let the page work. Not a timer: a background tab runs those about once a
	* second. Not scheduler.yield(): it goes on ahead of the timers of the page,
	* which then do not run until the proof of work is solved.
	*/
	function pause() {
		return new Promise((resolve) => {
			if (typeof MessageChannel === "undefined") {
				setTimeout(resolve, 0);
				return;
			}
			const { port1, port2 } = new MessageChannel();
			port1.onmessage = () => {
				port1.close();
				resolve();
			};
			port2.postMessage(null);
		});
	}
	/**
	* Find the solution for a token: `bits` comes from the server, 0 to 24. It
	* yields to the page every `batch` attempts, so the page stays responsive;
	* `signal` stops it.
	*/
	async function solve(token, bits, signal, batch = 2e3) {
		for (let n = 0;; n++) {
			if (zeroBits(sha256(`${token}:${n}`)) >= bits) return String(n);
			if (n % batch === batch - 1) {
				await pause();
				if (signal === null || signal === void 0 ? void 0 : signal.aborted) throw new Error("FetchIt: the proof of work was stopped");
			}
		}
	}
	// src/index.ts
	/**
	* Dispatch an event of FetchIt on its form, its detail checked against the
	* public types (FetchItEventMap). It bubbles to document, out of a shadow
	* root too. False when a listener cancelled it.
	*/
	function dispatch(type, detail, cancelable = true) {
		const { form } = detail;
		const event = new CustomEvent(type, {
			bubbles: true,
			composed: true,
			cancelable,
			detail
		});
		const reachesDocument = form.getRootNode({ composed: true }) === document;
		const proceed = form.dispatchEvent(event);
		return reachesDocument ? proceed : document.dispatchEvent(event);
	}
	/**
	* A FetchIt answer as the hooks and events get it: a processing snippet may
	* leave out the message or the data, or send a message that is not a string.
	*/
	function toResponse(answer) {
		const message = answer.message;
		const data = answer.data;
		return {
			success: answer.success,
			message: typeof message === "string" ? message : message == null ? "" : String(message),
			data: data !== null && typeof data === "object" ? data : {}
		};
	}
	/**
	* Date.now() from which a token of now is taken as filled in, given min_time
	* in seconds (X-FetchIt-Min-Time); 0 when there is none to wait for.
	*/
	function readyAt(minTime) {
		return minTime > 0 ? Date.now() + minTime * 1e3 + 250 : 0;
	}
	/**
	* Wait until Date.now() reaches the time.
	*/
	async function until(time) {
		const wait = time - Date.now();
		if (wait > 0) await new Promise((resolve) => setTimeout(resolve, wait));
	}
	/**
	* The time of config.timeout ran out before the server answered.
	*/
	var TimeoutError = class extends Error {
		constructor(seconds) {
			super(`FetchIt: no answer in ${seconds} s`);
			this.name = "TimeoutError";
		}
	};
	/**
	* The data is over config.maxSize or a file is over config.maxFileSize: the
	* form is not sent.
	*/
	var TooLargeError = class extends Error {
		constructor() {
			super("FetchIt: the data is over the limits of the server; the form is not sent");
			this.name = "TooLargeError";
		}
	};
	/**
	* A request that brought no answer: fetch() or upload() rejected, or the
	* connection dropped while the body was read (error), or the timeout ran out (a
	* TimeoutError). The attempt may be retried.
	*/
	var NoAnswer = class {
		constructor(error) {
			this.error = error;
		}
	};
	const unavailable = [
		502,
		503,
		504
	];
	/**
	* A UUID v4 for one submission and its retries (X-FetchIt-Submission).
	* crypto.randomUUID() is only there on https pages.
	*/
	function submissionKey() {
		if (typeof crypto.randomUUID === "function") return crypto.randomUUID();
		const bytes = crypto.getRandomValues(/* @__PURE__ */ new Uint8Array(16));
		bytes[6] = bytes[6] & 15 | 64;
		bytes[8] = bytes[8] & 63 | 128;
		const hex = Array.from(bytes, (byte) => byte.toString(16).padStart(2, "0")).join("");
		return `${hex.slice(0, 8)}-${hex.slice(8, 12)}-${hex.slice(12, 16)}-${hex.slice(16, 20)}-${hex.slice(20)}`;
	}
	/**
	* The data of the form with the button that sent it, as a submission without
	* JavaScript has it. A button that a listener took out of the form meanwhile
	* is left out: FormData would throw.
	*/
	function submittedData(form, submitter) {
		if (!submitter || submitter.form !== form) return new FormData(form);
		try {
			new FormData(document.createElement("form"), submitter);
		} catch {
			return new FormData(form, submitter);
		}
		const formData = new FormData(form);
		if (submitter.name && submitter.type !== "image" && !submitter.matches(":disabled")) formData.append(submitter.name, submitter.value);
		return formData;
	}
	/**
	* Whether the data has a file, chosen in a field or added in fetchit:before:
	* a file field left empty gives an empty file without a name.
	*/
	function hasFiles(formData) {
		return Array.from(formData.values()).some((value) => typeof value !== "string" && value.name !== "");
	}
	/**
	* The data of a submission as a string, to tell whether the form is sent
	* again with the same data: the fields of the form, without the token, the
	* proof of work and the captcha answer, which are new for each submission.
	* A file counts by its name, size, type and date; a file field left empty
	* (an empty file without a name, dated when the form data is made) counts
	* by the name of the field alone.
	*/
	function fingerprint(formData) {
		const skipped = [
			FetchIt.tokenField,
			FetchIt.powField,
			...captchaFields
		];
		const entries = [];
		formData.forEach((value, name) => {
			if (!skipped.includes(name)) {
				if (typeof value === "string") entries.push([name, value]);
				else if (value.name === "" && value.size === 0) entries.push([name]);
				else entries.push([
					name,
					value.name,
					String(value.size),
					value.type,
					String(value.lastModified)
				]);
			}
		});
		return JSON.stringify(entries);
	}
	var FetchIt = class FetchIt {
		constructor(form, config) {
			var _FetchIt$instances$ge;
			_defineProperty(this, "formData", void 0);
			_defineProperty(this, "listening", new AbortController());
			_defineProperty(this, "destroyed", false);
			_defineProperty(this, "tokenExchange", void 0);
			_defineProperty(this, "freshTokenReadyAt", 0);
			_defineProperty(this, "submissionState", null);
			_defineProperty(this, "unanswered", void 0);
			if (!(form instanceof HTMLFormElement)) throw new Error("FetchIt: the element is not a form");
			(_FetchIt$instances$ge = FetchIt.instances.get(form)) === null || _FetchIt$instances$ge === void 0 || _FetchIt$instances$ge.destroy();
			this.form = form;
			this.config = config;
			if (form.getAttribute("data-fetchit-state") === "sending" || form.hasAttribute("aria-busy")) this.showSubmissionState(null);
			this.request = new Request(this.config.actionUrl, {
				method: "post",
				credentials: "same-origin",
				headers: {
					"Accept": "application/json",
					"X-FetchIt-Action": this.config.action
				}
			});
			this.hideTrap();
			this.setMessageRoles();
			this.captcha = createCaptcha(this.form, this.config.captcha);
			this.prepareEvents();
			FetchIt.forms.push(this.form);
			FetchIt.instances.set(this.form, this);
		}
		/**
		* A Content-Security-Policy may block the style attribute of the trap
		* (FetchItGuard::fields()), but not the same style set by a script. The
		* style is needed next to "hidden": styles of the site may override
		* "hidden", and pages cached by an older version do not have it.
		*/
		hideTrap() {
			var _this$form$querySelec;
			const trap = (_this$form$querySelec = this.form.querySelector("input[name^=\"fetchit_\"][tabindex=\"-1\"]")) === null || _this$form$querySelec === void 0 ? void 0 : _this$form$querySelec.closest("div[aria-hidden]");
			const style = trap === null || trap === void 0 ? void 0 : trap.getAttribute("style");
			if (trap && style) trap.style.cssText = style;
		}
		prepareEvents() {
			const signal = this.listening.signal;
			this.form.addEventListener("submit", async (event) => {
				if (FetchIt.instances.get(this.form) !== this) return;
				event.preventDefault();
				if (this.pending) return;
				const formData = submittedData(this.form, event.submitter);
				const data = fingerprint(formData);
				formData.set("pageId", String(this.config.pageId));
				this.formData = formData;
				const focused = document.activeElement;
				this.clearErrors();
				this.clearFormMessages();
				FetchIt.notify("before");
				if (!dispatch("fetchit:before", {
					form: this.form,
					formData,
					fetchit: this
				})) return;
				if (this.isTooLarge(formData)) {
					this.failRequest(new TooLargeError(), formData);
					return;
				}
				this.pending = true;
				this.disableFields();
				this.showSubmissionState("sending");
				let shown = false;
				let leaving = false;
				let response;
				let redirect;
				try {
					var _this$config$captcha;
					try {
						const answer = await this.send(formData, data);
						if (answer === void 0) return;
						response = answer.response;
						redirect = answer.redirect;
					} catch (error) {
						this.failRequest(error, formData);
						return;
					}
					this.showSubmissionState(response.success ? "success" : "error");
					FetchIt.notify("after", response.message);
					if (!dispatch("fetchit:after", {
						form: this.form,
						formData,
						response,
						fetchit: this
					})) return;
					if (!response.success) {
						FetchIt.notify("error", response.message);
						if (!dispatch("fetchit:error", {
							form: this.form,
							formData,
							response,
							fetchit: this
						})) return;
						for (const [name, message] of Object.entries(response.data)) {
							if (!FetchIt.hasErrorMessage(message)) continue;
							this.setError(name, message);
						}
						this.setFormMessage("validation", response.message);
						shown = true;
						return;
					}
					this.clearErrors();
					this.setFormMessage("success", response.message);
					shown = true;
					FetchIt.notify("success", response.message);
					if (!dispatch("fetchit:success", {
						form: this.form,
						formData,
						response,
						fetchit: this,
						...redirect ? { redirect } : {}
					})) return;
					if (((_this$config$captcha = this.config.captcha) === null || _this$config$captcha === void 0 ? void 0 : _this$config$captcha.provider) !== "recaptcha") try {
						var _window$grecaptcha, _window$grecaptcha$re;
						(_window$grecaptcha = window.grecaptcha) === null || _window$grecaptcha === void 0 || (_window$grecaptcha$re = _window$grecaptcha.reset) === null || _window$grecaptcha$re === void 0 || _window$grecaptcha$re.call(_window$grecaptcha);
					} catch (error) {
						console.error(error);
					}
					if (this.config.clearFieldsOnSuccess) {
						this.preserveFormMessagesOnReset = true;
						this.form.reset();
						this.preserveFormMessagesOnReset = false;
					}
					if (redirect) try {
						leaving = this.navigate(redirect);
						if (leaving) {
							const restore = (pageEvent) => {
								if (pageEvent.persisted) {
									var _this$captcha;
									window.removeEventListener("pageshow", restore);
									this.enableFields();
									this.pending = false;
									(_this$captcha = this.captcha) === null || _this$captcha === void 0 || _this$captcha.reset();
								}
							};
							window.addEventListener("pageshow", restore, { signal: this.listening.signal });
						}
					} catch (error) {
						console.error("FetchIt: navigate() threw; the visitor stays on the page", error);
					}
				} catch (error) {
					if (shown || (response === null || response === void 0 ? void 0 : response.success)) console.error(error);
					else this.failRequest(error, formData);
				} finally {
					if (this.submissionState === "sending") this.showSubmissionState(null);
					if (!leaving) {
						var _this$captcha2;
						this.enableFields();
						this.pending = false;
						(_this$captcha2 = this.captcha) === null || _this$captcha2 === void 0 || _this$captcha2.reset();
					}
					if (shown && !(response === null || response === void 0 ? void 0 : response.success)) this.focusFirstError(focused);
				}
			}, { signal });
			this.form.addEventListener("reset", () => {
				this.unanswered = void 0;
				dispatch("fetchit:reset", {
					form: this.form,
					fetchit: this
				}, false);
				this.clearErrors();
				if (!this.preserveFormMessagesOnReset) {
					this.clearFormMessages();
					if (!this.pending) this.showSubmissionState(null);
				}
				FetchIt.notify("reset");
			}, { signal });
			["change", "input"].forEach((eventName) => {
				this.form.addEventListener(eventName, ({ target }) => {
					this.unanswered = void 0;
					this.clearError(target.getAttribute("name"));
				}, { signal });
			});
			this.form.addEventListener("focusin", () => {
				if (this.config.freshToken) this.awaitFreshToken().catch((error) => console.error(error));
				else this.solveAhead();
			}, {
				once: true,
				signal
			});
		}
		/**
		* The form is gone: forget it, remove its listeners, stop the proof of
		* work, remove the captcha widget. A submission waiting for the proof of
		* work or the captcha ends without a message; an answer already on its
		* way is handled as usual, but starts no new proof of work.
		*/
		destroy() {
			var _this$work, _this$captcha3;
			if (FetchIt.instances.get(this.form) !== this) return;
			this.destroyed = true;
			FetchIt.instances.delete(this.form);
			this.listening.abort();
			const index = FetchIt.forms.indexOf(this.form);
			if (index !== -1) FetchIt.forms.splice(index, 1);
			(_this$work = this.work) === null || _this$work === void 0 || _this$work.stop.abort();
			this.work = void 0;
			this.unanswered = void 0;
			(_this$captcha3 = this.captcha) === null || _this$captcha3 === void 0 || _this$captcha3.destroy();
		}
		/**
		* The request failed (network error), the body was not a FetchIt answer
		* (a PHP error page, HTML after a redirect, JSON from a firewall),
		* handling the answer threw, the captcha gave no answer to send, or the
		* data is too large to send: tell the visitor instead of failing
		* silently. An HTTP error status with a FetchIt answer goes the normal
		* way.
		*/
		failRequest(error, formData) {
			if (this.destroyed) return;
			this.showSubmissionState("error");
			console.error(error);
			const message = error instanceof CaptchaError && this.config.captchaErrorMessage || error instanceof TimeoutError && this.config.timeoutMessage || error instanceof TooLargeError && this.config.tooLargeMessage || this.config.requestErrorMessage || FetchIt.defaultRequestErrorMessage;
			FetchIt.notify("error", message);
			if (!dispatch("fetchit:error", {
				form: this.form,
				formData,
				response: null,
				error,
				fetchit: this
			})) return;
			this.setFormMessage("validation", message);
		}
		/**
		* Whether the data is over the limits of PHP: all of it against
		* config.maxSize, each file against config.maxFileSize. Only the values
		* count, a little less than the request, so data within post_max_size is
		* never stopped by maxSize. PHP would take a form with a file over
		* upload_max_filesize, but without the contents of the file.
		*/
		isTooLarge(formData) {
			const maxSize = this.config.maxSize || 1e400;
			const maxFileSize = this.config.maxFileSize || 1e400;
			let total = 0;
			let fileTooLarge = false;
			formData.forEach((value) => {
				const size = typeof value === "string" ? new Blob([value]).size : value.size;
				total += size;
				fileTooLarge || (fileTooLarge = typeof value !== "string" && size > maxFileSize);
			});
			return fileTooLarge || total > maxSize;
		}
		/**
		* Send the form and read the answer: the token exchange and the
		* protection once, then up to 1 + config.retries attempts with one
		* X-FetchIt-Submission key, a pause before each retry. The key is that of
		* the last submission when it got no FetchIt answer (the last attempt
		* failed or was still processed) and data, its fingerprint(), is the
		* same; it is kept for the next one when this one ends so too. Undefined
		* when the form was destroyed meanwhile. Throws why the last attempt failed when no
		* attempt brought a FetchIt answer.
		*/
		async send(formData, data) {
			if (this.config.freshToken) {
				await this.awaitFreshToken();
				const token = this.currentToken();
				if (token) formData.set(FetchIt.tokenField, token);
				await this.untilReady();
				if (this.destroyed) return;
			}
			await this.protectSubmission(formData);
			const retries = Math.min(Math.max(Math.floor(Number(this.config.retries) || 0), 0), 5);
			const unanswered = this.unanswered;
			const submission = retries > 0 ? data !== void 0 && (unanswered === null || unanswered === void 0 ? void 0 : unanswered.data) === data ? unanswered.key : submissionKey() : "";
			this.unanswered = void 0;
			for (let attempt = 0;; attempt++) {
				let failure;
				try {
					var _query$headers;
					const sent = await this.attempt(formData, submission);
					if (sent === void 0) return;
					const query = sent.query;
					const pending = ((_query$headers = query.headers) === null || _query$headers === void 0 ? void 0 : _query$headers.get("X-FetchIt-Refused")) === "pending";
					let body;
					try {
						body = await sent.read();
					} catch (error) {
						if (error instanceof NoAnswer || !unavailable.includes(query.status)) throw error;
						failure = error;
					}
					if (failure === void 0) {
						if (!FetchIt.isResponse(body)) {
							failure = /* @__PURE__ */ new Error(`FetchIt: unexpected answer from ${query.url || this.config.actionUrl} (HTTP ${query.status})`);
							if (!unavailable.includes(query.status)) throw failure;
						} else if (!pending || attempt >= retries) {
							const redirect = typeof body.redirect === "string" && body.redirect !== "" ? body.redirect : void 0;
							if (pending && submission) this.unanswered = {
								key: submission,
								data
							};
							return {
								response: toResponse(body),
								redirect
							};
						} else failure = /* @__PURE__ */ new Error("FetchIt: the form is still processed");
					}
				} catch (error) {
					if (!(error instanceof NoAnswer)) throw error;
					failure = error.error;
				}
				if (this.destroyed) return;
				if (attempt >= retries || !dispatch("fetchit:retry", {
					form: this.form,
					formData,
					attempt: attempt + 1,
					error: failure,
					fetchit: this
				})) {
					if (submission) this.unanswered = {
						key: submission,
						data
					};
					throw failure;
				}
				await new Promise((resolve) => setTimeout(resolve, Math.min(1e3 * 2 ** attempt, 8e3)));
				if (this.destroyed) return;
				const token = this.currentToken();
				if (token && token !== formData.get(FetchIt.tokenField)) {
					formData.set(FetchIt.tokenField, token);
					if (this.config.pow) formData.set(FetchIt.powField, await this.solution(token));
					if (this.destroyed) return;
				}
			}
		}
		/**
		* One attempt: the request and, when the server refused a stale token
		* or asked for more proof of work, once more with the new token.
		* Undefined when the form was destroyed meanwhile.
		*/
		async attempt(formData, submission) {
			var _query$headers2, _query$headers3, _query$headers$get, _query$headers4, _this$config$pow;
			let sent = await this.post(formData, submission);
			let query = sent.query;
			let next = (_query$headers2 = query.headers) === null || _query$headers2 === void 0 ? void 0 : _query$headers2.get("X-FetchIt-Token");
			this.updateToken(next);
			const refused = (_query$headers3 = query.headers) === null || _query$headers3 === void 0 ? void 0 : _query$headers3.get("X-FetchIt-Refused");
			const bits = Number((_query$headers$get = (_query$headers4 = query.headers) === null || _query$headers4 === void 0 ? void 0 : _query$headers4.get("X-FetchIt-Pow")) !== null && _query$headers$get !== void 0 ? _query$headers$get : 0);
			if (next && (refused === "token" || refused === "pow" && bits > ((_this$config$pow = this.config.pow) !== null && _this$config$pow !== void 0 ? _this$config$pow : 0))) {
				var _query$headers6;
				sent.done();
				if (refused === "pow") this.config.pow = bits;
				if (refused === "token") {
					var _query$headers$get2, _query$headers5;
					await until(readyAt(Number((_query$headers$get2 = (_query$headers5 = query.headers) === null || _query$headers5 === void 0 ? void 0 : _query$headers5.get("X-FetchIt-Min-Time")) !== null && _query$headers$get2 !== void 0 ? _query$headers$get2 : 0)));
					if (this.destroyed) return;
				}
				formData.set(FetchIt.tokenField, next);
				if (this.config.pow) formData.set(FetchIt.powField, await this.solution(next));
				sent = await this.post(formData, submission);
				query = sent.query;
				next = (_query$headers6 = query.headers) === null || _query$headers6 === void 0 ? void 0 : _query$headers6.get("X-FetchIt-Token");
				this.updateToken(next);
			}
			if (refused === "captcha" && !this.config.captcha) console.warn("FetchIt: the server asks for a captcha this page does not have; the page may come from a cache made before the captcha was turned on");
			return sent;
		}
		/**
		* POST the form, one with files through upload(). Without a key and a
		* timeout exactly as before; with them the X-FetchIt-Submission header
		* and an abort after config.timeout, which also covers reading the body.
		* A rejection, or a body read stopped by the timeout or a dropped
		* connection, becomes a NoAnswer.
		*/
		async post(formData, submission) {
			const timeout = Math.max(Number(this.config.timeout) || 0, 0);
			const init = {
				method: "post",
				body: formData
			};
			if (submission) {
				const headers = new Headers(this.request.headers);
				headers.set("X-FetchIt-Submission", submission);
				init.headers = headers;
			}
			let timer;
			let timedOut = false;
			if (timeout > 0) {
				const stop = new AbortController();
				init.signal = stop.signal;
				timer = setTimeout(() => {
					timedOut = true;
					stop.abort();
				}, timeout * 1e3);
			}
			const done = () => clearTimeout(timer);
			let query;
			try {
				query = await (hasFiles(formData) ? this.upload(formData, init) : fetch(this.request, init));
			} catch (error) {
				done();
				throw new NoAnswer(timedOut ? new TimeoutError(timeout) : error);
			}
			const read = async () => {
				try {
					return await query.json();
				} catch (error) {
					if (timedOut) throw new NoAnswer(new TimeoutError(timeout));
					throw error instanceof TypeError ? new NoAnswer(error) : error;
				} finally {
					done();
				}
			};
			return {
				query,
				read,
				done
			};
		}
		/**
		* fetch() of a form with files through XMLHttpRequest: fetch() does not
		* tell how much of the body is sent (fetchit:progress). It resolves when
		* the whole answer came, so a connection dropped in the middle of the
		* answer rejects too and the new token in its headers is lost: the next
		* submission is refused and sent once more by attempt(). An abort rejects
		* as a failed connection does; post() tells a timeout apart.
		*/
		upload(formData, init) {
			return new Promise((resolve, reject) => {
				var _init$headers, _init$signal;
				const xhr = new XMLHttpRequest();
				xhr.open("POST", this.request.url);
				xhr.responseType = "arraybuffer";
				new Headers((_init$headers = init.headers) !== null && _init$headers !== void 0 ? _init$headers : this.request.headers).forEach((value, name) => xhr.setRequestHeader(name, value));
				xhr.upload.onprogress = ({ loaded, total }) => {
					if (!this.destroyed) dispatch("fetchit:progress", {
						form: this.form,
						formData,
						loaded,
						total,
						fetchit: this
					}, false);
				};
				xhr.onload = () => resolve({
					status: xhr.status,
					url: xhr.responseURL,
					headers: { get: (name) => xhr.getResponseHeader(name) },
					json: () => new Response(xhr.response).json()
				});
				xhr.onerror = xhr.onabort = xhr.ontimeout = ({ type }) => reject(/* @__PURE__ */ new TypeError(`FetchIt: could not send the form to ${this.request.url} (${type})`));
				(_init$signal = init.signal) === null || _init$signal === void 0 || _init$signal.addEventListener("abort", () => xhr.abort());
				xhr.send(formData);
			});
		}
		/**
		* Add the solution of the proof of work and the captcha's answer.
		*/
		async protectSubmission(formData) {
			var _this$captcha4;
			if (this.config.pow) {
				var _formData$get;
				const token = String((_formData$get = formData.get(FetchIt.tokenField)) !== null && _formData$get !== void 0 ? _formData$get : "");
				formData.set(FetchIt.powField, await this.solution(token));
			}
			await ((_this$captcha4 = this.captcha) === null || _this$captcha4 === void 0 ? void 0 : _this$captcha4.answer(formData));
		}
		/**
		* The solution of the proof of work for a token, started once; solving
		* for another token stops it.
		*/
		solution(token) {
			var _this$work2;
			if (((_this$work2 = this.work) === null || _this$work2 === void 0 ? void 0 : _this$work2.token) !== token) {
				var _this$work3, _this$config$pow2;
				(_this$work3 = this.work) === null || _this$work3 === void 0 || _this$work3.stop.abort();
				const stop = new AbortController();
				const solution = solve(token, (_this$config$pow2 = this.config.pow) !== null && _this$config$pow2 !== void 0 ? _this$config$pow2 : 0, stop.signal);
				const work = {
					token,
					solution,
					stop
				};
				this.work = work;
				solution.catch(() => {
					if (this.work === work) this.work = void 0;
				});
			}
			return this.work.solution;
		}
		/**
		* Start solving for the token of the form, so the solution is ready by the
		* time the visitor sends it.
		*/
		solveAhead() {
			if (this.destroyed) return;
			const token = this.currentToken();
			if (this.config.pow && token) this.solution(token).catch((error) => {
				var _this$work4;
				if (((_this$work4 = this.work) === null || _this$work4 === void 0 ? void 0 : _this$work4.token) === token) console.error(error);
			});
		}
		/**
		* Exchange the token of the page for a fresh one, once: a page from a
		* full-page cache holds a token many visitors got.
		*/
		awaitFreshToken() {
			var _this$tokenExchange;
			(_this$tokenExchange = this.tokenExchange) !== null && _this$tokenExchange !== void 0 || (this.tokenExchange = this.exchangeToken());
			return this.tokenExchange;
		}
		/**
		* Ask the server for a fresh token (FetchItGuard::exchange()). A failed
		* exchange keeps the token of the page: the retry after a refusal still
		* covers it. destroy() stops it quietly.
		*/
		async exchangeToken() {
			const token = this.currentToken();
			let fresh;
			if (token) {
				const body = new FormData();
				body.set(FetchIt.tokenField, token);
				body.set("pageId", String(this.config.pageId));
				try {
					var _answer$headers;
					const answer = await fetch(this.config.actionUrl, {
						method: "post",
						credentials: "same-origin",
						headers: {
							"X-FetchIt-Action": this.config.action,
							"X-FetchIt-Exchange": "1"
						},
						body,
						signal: this.listening.signal
					});
					fresh = (_answer$headers = answer.headers) === null || _answer$headers === void 0 ? void 0 : _answer$headers.get("X-FetchIt-Token");
					if (fresh) {
						var _answer$headers$get, _this$config$pow3, _answer$headers$get2;
						const bits = Number((_answer$headers$get = answer.headers.get("X-FetchIt-Pow")) !== null && _answer$headers$get !== void 0 ? _answer$headers$get : 0);
						if (bits > ((_this$config$pow3 = this.config.pow) !== null && _this$config$pow3 !== void 0 ? _this$config$pow3 : 0)) this.config.pow = bits;
						const minTime = Number((_answer$headers$get2 = answer.headers.get("X-FetchIt-Min-Time")) !== null && _answer$headers$get2 !== void 0 ? _answer$headers$get2 : 0);
						this.freshTokenReadyAt = readyAt(minTime);
					} else if (!this.destroyed) {
						var _answer$headers$get3, _answer$headers2;
						console.warn(`FetchIt: no fresh token (${(_answer$headers$get3 = (_answer$headers2 = answer.headers) === null || _answer$headers2 === void 0 ? void 0 : _answer$headers2.get("X-FetchIt-Refused")) !== null && _answer$headers$get3 !== void 0 ? _answer$headers$get3 : `HTTP ${answer.status}`}); the form keeps the token of the page`);
					}
				} catch (error) {
					if (!this.destroyed) console.warn("FetchIt: could not get a fresh token; the form keeps the token of the page", error);
				}
			}
			if (this.destroyed) return;
			if (fresh) this.updateToken(fresh);
			else this.solveAhead();
		}
		/**
		* Wait until the fill time of the server has passed since the exchange.
		*/
		async untilReady() {
			await until(this.freshTokenReadyAt);
		}
		/**
		* The token in the form now.
		*/
		currentToken() {
			var _this$form$querySelec2;
			return (_this$form$querySelec2 = this.form.querySelector(`input[name="${FetchIt.tokenField}"]`)) === null || _this$form$querySelec2 === void 0 ? void 0 : _this$form$querySelec2.value;
		}
		/**
		* The protection token is single-use: every answer brings the next one.
		* The value attribute changes too, so a form reset keeps it.
		*/
		updateToken(token) {
			if (!token) return;
			this.form.querySelectorAll(`input[name="${FetchIt.tokenField}"]`).forEach((input) => {
				input.value = token;
				input.defaultValue = token;
			});
			this.solveAhead();
		}
		/**
		* Show the state of the submission on the form, for CSS:
		* data-fetchit-state (config.formState) and aria-busy while it is sent
		* (config.ariaBusy). A config without them, from a page cached by an
		* earlier version, has both on. Null removes the state. A destroyed
		* instance leaves a form that has a new instance alone, and keeps its
		* own state as it was.
		*/
		setSubmissionState(state) {
			if (this.destroyed && FetchIt.instances.has(this.form)) return;
			this.submissionState = state;
			if (this.config.formState !== false) {
				if (state) this.form.setAttribute("data-fetchit-state", state);
				else this.form.removeAttribute("data-fetchit-state");
			}
			if (this.config.ariaBusy !== false) {
				if (state === "sending") this.form.setAttribute("aria-busy", "true");
				else this.form.removeAttribute("aria-busy");
			}
		}
		/**
		* setSubmissionState() for the submission: one a class of the site made
		* that throws is logged; it must not keep the form from being sent.
		*/
		showSubmissionState(state) {
			try {
				this.setSubmissionState(state);
			} catch (error) {
				console.error("FetchIt: setSubmissionState() threw; the form does not show its state", error);
			}
		}
		/**
		* Go to the page of a successful answer: an http(s) address only,
		* relative ones against the page. True when the page is left (a change of
		* the hash of the same page is not leaving).
		*/
		navigate(url) {
			let target;
			try {
				target = new URL(url, window.location.href);
			} catch {
				console.error(`FetchIt: the redirect ${url} is not an address; the visitor stays on the page`);
				return false;
			}
			if (target.protocol !== "http:" && target.protocol !== "https:") {
				console.error(`FetchIt: the redirect ${url} is not an http(s) address; the visitor stays on the page`);
				return false;
			}
			const here = new URL(window.location.href);
			const sameDocument = target.hash !== "" && target.href.split("#")[0] === here.href.split("#")[0];
			window.location.assign(target.href);
			return !sameDocument;
		}
		/**
		* Give the messages of the form a role for screen readers, unless they
		* have one of their own. A message hidden with display: none becomes a live
		* region only together with its text: an alert is usually announced then, a
		* status not always.
		*/
		setMessageRoles() {
			this.form.querySelectorAll("[data-success]:not([role])").forEach((element) => element.setAttribute("role", "status"));
			this.form.querySelectorAll("[data-validation-error]:not([role])").forEach((element) => element.setAttribute("role", "alert"));
		}
		/**
		* Focus the first invalid field that takes the focus: a hidden one does
		* not (config.focusError; a config without it, from a page cached by an
		* earlier version, has it on). Focus that left the form since the
		* submission stays: the visitor went elsewhere, or a dialog with the
		* message took it. focused is the element that had it at the submission.
		*/
		focusFirstError(focused) {
			const active = document.activeElement;
			if (this.config.focusError === false || active && active !== focused && active !== document.body && !this.form.contains(active)) return;
			this.elements.filter((field) => field.getAttribute("aria-invalid") === "true").some((field) => {
				const before = document.activeElement;
				field.focus();
				return document.activeElement === field || document.activeElement !== before;
			});
		}
		clearErrors() {
			this.fields.forEach((field) => this.clearError(field.getAttribute("name")));
		}
		clearError(name) {
			const fields = this.getFields(name);
			fields.forEach((field) => {
				if (this.inputInvalidClasses) field.classList.remove(...this.inputInvalidClasses);
				field.removeAttribute("aria-invalid");
			});
			const errors = this.getErrors(name);
			errors.forEach((error) => {
				fields.forEach((field) => FetchIt.unlink(field, error.id));
				error.style.display = "none";
				error.innerHTML = "";
			});
			const customErrors = this.getCustomErrors(name);
			if (this.customInvalidClasses) customErrors.forEach(({ classList }) => classList.remove(...this.customInvalidClasses));
			return {
				fields,
				errors,
				customErrors
			};
		}
		setError(name, message = "") {
			if (!FetchIt.hasErrorMessage(message)) return;
			const fields = this.getFields(name);
			fields.forEach((field) => {
				if (this.inputInvalidClasses) field.classList.add(...this.inputInvalidClasses);
				field.setAttribute("aria-invalid", "true");
			});
			if (this.customInvalidClasses) this.getCustomErrors(name).forEach(({ classList }) => classList.add(...this.customInvalidClasses));
			this.getErrors(name).forEach((error) => {
				const safeMessage = FetchIt.sanitizeHTML(String(message)).trim();
				error.style.display = "";
				error.textContent = safeMessage;
				error.id || (error.id = FetchIt.newErrorId());
				fields.forEach((field) => FetchIt.link(field, error.id));
			});
		}
		clearFormMessages() {
			this.form.querySelectorAll("[data-success], [data-validation-error]").forEach((element) => {
				element.style.display = "none";
				element.textContent = "";
			});
		}
		setFormMessage(type, message = "") {
			const safeMessage = FetchIt.sanitizeHTML(String(message)).trim();
			if (safeMessage === "") return;
			const showSelector = type === "success" ? "[data-success]" : "[data-validation-error]";
			const hideSelector = type === "success" ? "[data-validation-error]" : "[data-success]";
			this.form.querySelectorAll(hideSelector).forEach((element) => {
				element.style.display = "none";
				element.textContent = "";
			});
			this.form.querySelectorAll(showSelector).forEach((element) => {
				element.style.display = "";
				element.textContent = safeMessage;
			});
		}
		enableFields() {
			this.elements.filter((field) => {
				var _this$disabledBefore;
				return !((_this$disabledBefore = this.disabledBefore) === null || _this$disabledBefore === void 0 ? void 0 : _this$disabledBefore.includes(field));
			}).forEach((field) => field.removeAttribute("disabled"));
		}
		disableFields() {
			this.disabledBefore = this.elements.filter((field) => field.hasAttribute("disabled"));
			this.elements.forEach((field) => field.setAttribute("disabled", ""));
		}
		getFields(name) {
			if (!name) return [];
			const value = FetchIt.escapeAttribute(name);
			return Array.from(this.form.querySelectorAll(`[name="${value}"], [name="${value}[]"]`));
		}
		getErrors(name) {
			if (!name) return [];
			const value = FetchIt.escapeAttribute(name.replace(/\[\]$/, ""));
			return Array.from(this.form.querySelectorAll(`[data-error="${value}"], [data-error="${value}[]"]`));
		}
		getCustomErrors(name) {
			if (!name) return [];
			const value = FetchIt.escapeAttribute(name.replace(/\[\]$/, ""));
			return Array.from(this.form.querySelectorAll(`[data-custom="${value}"], [data-custom="${value}[]"]`));
		}
		get elements() {
			return Array.from(this.form.elements);
		}
		get fields() {
			return this.elements.filter(({ tagName }) => [
				"select",
				"input",
				"textarea"
			].includes(tagName.toLowerCase()));
		}
		get inputInvalidClasses() {
			return this.config.inputInvalidClass ? this.config.inputInvalidClass.split(" ") : [];
		}
		get customInvalidClasses() {
			return this.config.customInvalidClass ? this.config.customInvalidClass.split(" ") : [];
		}
		/**
		* Escape a value for a double-quoted attribute selector: only " and \
		* need it there.
		*/
		static escapeAttribute(value) {
			return value.replace(/["\\]/g, "\\$&");
		}
		/**
		* An id no element of the page has, for a [data-error] without one.
		*/
		static newErrorId() {
			let id;
			do
				id = `fetchit-error-${++FetchIt.lastErrorId}`;
			while (document.getElementById(id));
			return id;
		}
		/**
		* Link a field to its error through aria-describedby; the other ids there,
		* a hint of the field for example, stay.
		*/
		static link(field, id) {
			const ids = FetchIt.describedBy(field);
			if (!ids.includes(id)) {
				var _FetchIt$links$get;
				field.setAttribute("aria-describedby", [...ids, id].join(" "));
				FetchIt.links.set(field, [...(_FetchIt$links$get = FetchIt.links.get(field)) !== null && _FetchIt$links$get !== void 0 ? _FetchIt$links$get : [], id]);
			}
		}
		/**
		* Take a link made by link() away. One the site wrote itself stays: a site
		* that shows its errors on its own would not get it back.
		*/
		static unlink(field, id) {
			var _FetchIt$links$get2;
			const links = (_FetchIt$links$get2 = FetchIt.links.get(field)) !== null && _FetchIt$links$get2 !== void 0 ? _FetchIt$links$get2 : [];
			if (!links.includes(id)) return;
			FetchIt.links.set(field, links.filter((other) => other !== id));
			const ids = FetchIt.describedBy(field).filter((other) => other !== id);
			if (ids.length) field.setAttribute("aria-describedby", ids.join(" "));
			else field.removeAttribute("aria-describedby");
		}
		static describedBy(field) {
			var _field$getAttribute;
			return ((_field$getAttribute = field.getAttribute("aria-describedby")) !== null && _field$getAttribute !== void 0 ? _field$getAttribute : "").split(/\s+/).filter(Boolean);
		}
		/**
		* Call a FetchIt.Message hook. A broken notifier is logged; it must not
		* keep the answer from the form.
		*/
		static notify(hook, message) {
			try {
				var _FetchIt$Message, _FetchIt$Message$hook;
				(_FetchIt$Message = FetchIt.Message) === null || _FetchIt$Message === void 0 || (_FetchIt$Message$hook = _FetchIt$Message[hook]) === null || _FetchIt$Message$hook === void 0 || _FetchIt$Message$hook.call(_FetchIt$Message, message);
			} catch (error) {
				console.error(`FetchIt: FetchIt.Message.${hook}() threw; the visitor did not get this notification`, error);
			}
		}
		/**
		* Whether a value looks like a FetchIt answer: an object with a boolean
		* success. The message and the data are not checked.
		*/
		static isResponse(value) {
			return typeof value === "object" && value !== null && typeof value.success === "boolean";
		}
		static sanitizeHTML(str = "") {
			return stripTags(str);
		}
		static hasErrorMessage(message = "") {
			return FetchIt.sanitizeHTML(String(message)).trim() !== "";
		}
		static createNotifier(options) {
			return createNotifier(options);
		}
		/**
		* The built-in notifier, when asked for. A FetchIt.Message of the site
		* wins over it; one with neither success nor error (a spinner in before
		* and after) gets the built-in ones.
		*/
		static useNotifier(options) {
			if (!options.defaultNotifier) return;
			const message = FetchIt.Message;
			if (message === void 0) FetchIt.Message = createNotifier({ closeLabel: options.notifierCloseLabel });
			else if (!message.success && !message.error) Object.assign(message, createNotifier({ closeLabel: options.notifierCloseLabel }));
		}
		/**
		* Handle the forms of the page and those inserted later, and forget the
		* removed ones: start() or the inline code of the page calls it on
		* DOMContentLoaded.
		*/
		static observe(options = {}) {
			FetchIt.useNotifier(options);
			if (FetchIt.observer) return;
			FetchIt.started = this;
			FetchIt.observer = new MutationObserver((records) => this.mutated(records));
			FetchIt.observer.observe(document.documentElement, {
				childList: true,
				subtree: true
			});
			this.init(document);
		}
		/**
		* Handle the forms in root, root itself included, that carry their
		* config (or were started by create() on a page cached by FetchIt 4.0)
		* and have no instance yet. A form that cannot start is logged and sent
		* the usual way; the others start all the same.
		*/
		static init(root = document) {
			const Class = this === FetchIt && FetchIt.started ? FetchIt.started : this;
			const selector = "form[data-fetchit]";
			const forms = Array.from(root.querySelectorAll(selector));
			if (root instanceof HTMLFormElement && root.matches(selector)) forms.unshift(root);
			forms.forEach((form) => {
				var _form$getAttribute;
				if (FetchIt.instances.has(form)) return;
				const config = form.hasAttribute(FetchIt.configAttribute) ? FetchIt.readConfig(form) : FetchIt.legacy.get((_form$getAttribute = form.getAttribute("data-fetchit")) !== null && _form$getAttribute !== void 0 ? _form$getAttribute : "");
				if (!config) return;
				try {
					FetchIt.instances.set(form, new Class(form, config));
				} catch (error) {
					console.error(`FetchIt: could not start the form ${config.action}; it is sent without FetchIt`, form, error);
				}
			});
		}
		/**
		* The config of a form, or null (logged) when it is not valid: the form
		* is then sent the usual way.
		*/
		static readConfig(form) {
			let reason = "it has no action, actionUrl or pageId";
			try {
				var _form$getAttribute2;
				const config = JSON.parse((_form$getAttribute2 = form.getAttribute(FetchIt.configAttribute)) !== null && _form$getAttribute2 !== void 0 ? _form$getAttribute2 : "");
				if (FetchIt.isConfig(config)) {
					if (config.action === form.getAttribute("data-fetchit")) return config;
					reason = "its action is not the data-fetchit of the form";
				}
			} catch (error) {
				reason = error instanceof Error ? error.message : String(error);
			}
			console.error(`FetchIt: the form has no valid ${FetchIt.configAttribute} (${reason}); it is sent without FetchIt`, form);
			return null;
		}
		/**
		* What the script cannot do without: the key of the form, where to send
		* it and the page it belongs to.
		*/
		static isConfig(value) {
			if (value === null || typeof value !== "object") return false;
			const config = value;
			return typeof config.action === "string" && config.action !== "" && typeof config.actionUrl === "string" && (typeof config.pageId === "string" || typeof config.pageId === "number");
		}
		/**
		* Inserted forms get an instance; removed ones are destroyed. The
		* records come after the whole batch of changes, so a form moved within
		* the page is connected again by then and is kept; one put back in a
		* later task (a modal opened again) gets a new instance.
		*/
		static mutated(records) {
			const removed = [];
			records.forEach((record) => {
				record.addedNodes.forEach((node) => {
					if (node instanceof Element) this.init(node);
				});
				removed.push(...Array.from(record.removedNodes));
			});
			if (!removed.length) return;
			FetchIt.instances.forEach((instance) => {
				const form = instance.form;
				if (!form.isConnected && removed.some((node) => node.contains(form))) instance.destroy();
			});
		}
		static create(config) {
			FetchIt.useNotifier(config);
			if (!config.action) throw new Error("FetchIt: the config has no action");
			const selector = `form[data-fetchit="${FetchIt.escapeAttribute(config.action)}"]`;
			const forms = document.querySelectorAll(selector);
			if (!forms.length) console.warn(`FetchIt: no form matches ${selector}`);
			FetchIt.legacy.set(config.action, config);
			forms.forEach((form) => {
				var _FetchIt$instances$ge2;
				return (_FetchIt$instances$ge2 = FetchIt.instances.get(form)) !== null && _FetchIt$instances$ge2 !== void 0 ? _FetchIt$instances$ge2 : new this(form, config);
			});
			this.observe();
		}
	};
	_defineProperty(FetchIt, "forms", []);
	_defineProperty(FetchIt, "instances", /* @__PURE__ */ new Map());
	_defineProperty(FetchIt, "observer", void 0);
	_defineProperty(FetchIt, "started", void 0);
	_defineProperty(FetchIt, "configAttribute", "data-fetchit-config");
	_defineProperty(FetchIt, "legacy", /* @__PURE__ */ new Map());
	_defineProperty(FetchIt, "defaultRequestErrorMessage", "Could not send the form. Please try again.");
	_defineProperty(FetchIt, "tokenField", "fetchit_token");
	_defineProperty(FetchIt, "powField", "fetchit_pow");
	_defineProperty(FetchIt, "lastErrorId", 0);
	_defineProperty(FetchIt, "links", /* @__PURE__ */ new WeakMap());
	_defineProperty(FetchIt, "events", {
		before: "fetchit:before",
		success: "fetchit:success",
		error: "fetchit:error",
		after: "fetchit:after",
		reset: "fetchit:reset",
		retry: "fetchit:retry",
		progress: "fetchit:progress"
	});
	window.FetchIt = FetchIt;
	/**
	* Start the forms of the page with the options in its <meta name="fetchit">,
	* so no inline code is needed, which a Content-Security-Policy may block.
	* Without the tag the inline code of the page starts the forms: a page cached
	* by FetchIt 4.0 never had it, and the code for a class of the site takes it
	* out, as start() does, so the forms are started once.
	*/
	function start() {
		const meta = document.querySelector("meta[name=\"fetchit\"]");
		if (!meta) return;
		meta.remove();
		const name = meta.getAttribute("data-class") || "FetchIt";
		const Class = name.split(".").reduce((value, key) => value === null || value === void 0 ? void 0 : value[key], window);
		if (!Class || typeof Class.observe !== "function" && typeof Class.create !== "function") {
			const root = name.split(".")[0];
			console.error(`FetchIt: ${name} is not loaded; check that its script loads and the setting fetchit.frontend.js.classname. Where a Content-Security-Policy blocks inline scripts, the class must be reachable from window: window.${root} = ${root}`);
			return;
		}
		if (typeof Class.create === "function" && (typeof Class.observe !== "function" || Class !== window.FetchIt && Object.prototype.hasOwnProperty.call(Class, "create"))) {
			const actions = /* @__PURE__ */ new Set();
			document.querySelectorAll(`form[${FetchIt.configAttribute}]`).forEach((form) => {
				const config = FetchIt.readConfig(form);
				if (!config || actions.has(config.action)) return;
				actions.add(config.action);
				try {
					Class.create(config);
				} catch (error) {
					console.error("FetchIt: could not start the form; it is sent without FetchIt", form, error);
				}
			});
		}
		if (typeof Class.observe === "function") Class.observe(JSON.parse(meta.content));
	}
	window.addEventListener("DOMContentLoaded", () => document.addEventListener("DOMContentLoaded", start, { once: true }), true);
	window.addEventListener("load", start);
	if (document.readyState === "complete") start();
})();
