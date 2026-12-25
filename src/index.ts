import { CaptchaError, captchaFields, createCaptcha, type Captcha } from './captcha'
import { createNotifier } from './notifier'
import { solve } from './pow'
import { stripTags } from './text'

/**
 * Dispatch an event of FetchIt on its form, its detail checked against the
 * public types (FetchItEventMap). It bubbles to document, out of a shadow
 * root too. False when a listener cancelled it.
 */
function dispatch<K extends keyof FetchItEventMap> (type: K, detail: FetchItEventMap[K]['detail'], cancelable = true): boolean {
  const { form } = detail;
  const event = new CustomEvent(type, { bubbles: true, composed: true, cancelable, detail });
  // Before the listeners run, as they may take the form off the page.
  const reachesDocument = form.getRootNode({ composed: true }) === document;
  const proceed = form.dispatchEvent(event);
  // The event of a form already off the page does not bubble to document. The
  // same event goes there, so it stays cancelled if a listener cancelled it.
  return reachesDocument ? proceed : document.dispatchEvent(event);
}

/**
 * A FetchIt answer as the hooks and events get it: a processing snippet may
 * leave out the message or the data, or send a message that is not a string.
 */
function toResponse (answer: FetchItAnswer): FetchItResponse {
  const message = answer.message;
  const data = answer.data;
  return {
    success: answer.success,
    message: typeof message === 'string' ? message : (message == null ? '' : String(message)),
    data: data !== null && typeof data === 'object' ? data as FetchItResponse['data'] : {},
  };
}

/**
 * Date.now() from which a token of now is taken as filled in, given min_time
 * in seconds (X-FetchIt-Min-Time); 0 when there is none to wait for.
 */
function readyAt (minTime: number): number {
  // The server counts whole seconds; a little more keeps clear of it.
  return minTime > 0 ? Date.now() + minTime * 1000 + 250 : 0;
}

/**
 * Wait until Date.now() reaches the time.
 */
async function until (time: number): Promise<void> {
  const wait = time - Date.now();
  if (wait > 0) {
    await new Promise(resolve => setTimeout(resolve, wait));
  }
}

/**
 * The time of config.timeout ran out before the server answered.
 */
class TimeoutError extends Error {
  constructor (seconds: number) {
    super(`FetchIt: no answer in ${seconds} s`);
    this.name = 'TimeoutError';
  }
}

/**
 * The data is over config.maxSize or a file is over config.maxFileSize: the
 * form is not sent.
 */
class TooLargeError extends Error {
  constructor () {
    super('FetchIt: the data is over the limits of the server; the form is not sent');
    this.name = 'TooLargeError';
  }
}

/**
 * A request that brought no answer: fetch() or upload() rejected, or the
 * connection dropped while the body was read (error), or the timeout ran out (a
 * TimeoutError). The attempt may be retried.
 */
class NoAnswer {
  constructor (readonly error: unknown) {}
}

/**
 * What FetchIt reads of an answer, of fetch() or of upload().
 */
type Answer = Pick<Response, 'status' | 'url' | 'json'> & { headers: Pick<Headers, 'get'> };

/**
 * A request whose headers came (with upload() the body too): read() reads the body within the same
 * timeout, done() stops the timeout of a body left unread.
 */
interface Sent {
  query: Answer;
  read (): Promise<unknown>;
  done (): void;
}

// Answers of a proxy whose server did not take the request: retried when
// they are not FetchIt answers.
const unavailable = [502, 503, 504];

/**
 * A UUID v4 for one submission and its retries (X-FetchIt-Submission).
 * crypto.randomUUID() is only there on https pages.
 */
function submissionKey (): string {
  if (typeof crypto.randomUUID === 'function') {
    return crypto.randomUUID();
  }
  const bytes = crypto.getRandomValues(new Uint8Array(16));
  bytes[6] = (bytes[6]! & 0x0f) | 0x40;
  bytes[8] = (bytes[8]! & 0x3f) | 0x80;
  const hex = Array.from(bytes, byte => byte.toString(16).padStart(2, '0')).join('');
  return `${hex.slice(0, 8)}-${hex.slice(8, 12)}-${hex.slice(12, 16)}-${hex.slice(16, 20)}-${hex.slice(20)}`;
}

/**
 * The data of the form with the button that sent it, as a submission without
 * JavaScript has it. A button that a listener took out of the form meanwhile
 * is left out: FormData would throw.
 */
function submittedData (form: HTMLFormElement, submitter: HTMLButtonElement | HTMLInputElement | null | undefined): FormData {
  if (!submitter || submitter.form !== form) {
    return new FormData(form);
  }
  try {
    // Throws, as the button is not of this form, where FormData knows the
    // second argument; older browsers ignore it.
    new FormData(document.createElement('form'), submitter);
  } catch {
    return new FormData(form, submitter);
  }
  const formData = new FormData(form);
  // The coordinates of an image button are not known here.
  if (submitter.name && submitter.type !== 'image' && !submitter.matches(':disabled')) {
    formData.append(submitter.name, submitter.value);
  }
  return formData;
}

/**
 * Whether the data has a file, chosen in a field or added in fetchit:before:
 * a file field left empty gives an empty file without a name.
 */
function hasFiles (formData: FormData): boolean {
  return Array.from(formData.values()).some(value => typeof value !== 'string' && value.name !== '');
}

/**
 * The data of a submission as a string, to tell whether the form is sent
 * again with the same data: the fields of the form, without the token, the
 * proof of work and the captcha answer, which are new for each submission.
 * A file counts by its name, size, type and date; a file field left empty
 * (an empty file without a name, dated when the form data is made) counts
 * by the name of the field alone.
 */
function fingerprint (formData: FormData): string {
  const skipped = [FetchIt.tokenField, FetchIt.powField, ...captchaFields];
  const entries: string[][] = [];
  formData.forEach((value, name) => {
    if (!skipped.includes(name)) {
      if (typeof value === 'string') {
        entries.push([name, value]);
      } else if (value.name === '' && value.size === 0) {
        entries.push([name]);
      } else {
        entries.push([name, value.name, String(value.size), value.type, String(value.lastModified)]);
      }
    }
  });
  return JSON.stringify(entries);
}

class FetchIt implements FetchItInstance {
  declare static Message?: FetchItMessage;
  static forms: HTMLFormElement[] = [];
  static instances = new Map<HTMLFormElement, FetchIt>();
  // Started once per page by observe(): it initialises inserted forms and
  // destroys removed ones.
  static observer: MutationObserver | undefined = undefined;
  // The class that called observe(): a class of the site, or FetchIt.
  static started: typeof FetchIt | undefined = undefined;
  // Where the snippet puts the config of a form.
  static readonly configAttribute = 'data-fetchit-config';
  // The configs create() got on a page cached by FetchIt 4.0, by action: its
  // forms have no config of their own, and one put back is started again.
  static legacy = new Map<string, FetchItConfig>();
  // Used when the page config has no requestErrorMessage (a page cached by 1.1.3).
  static defaultRequestErrorMessage = 'Could not send the form. Please try again.';
  // The hidden field of the spam protection (FetchItGuard::TOKEN).
  static tokenField = 'fetchit_token';
  // The field with the solution of the proof of work (FetchItGuard::POW).
  static powField = 'fetchit_pow';
  // The number of the last id newErrorId() made.
  static lastErrorId = 0;
  // The ids link() added to aria-describedby, by field.
  static links = new WeakMap<Element, string[]>();
  static events = {
    before: 'fetchit:before',
    success: 'fetchit:success',
    error: 'fetchit:error',
    after: 'fetchit:after',
    reset: 'fetchit:reset',
    retry: 'fetchit:retry',
    progress: 'fetchit:progress',
  } as const

  declare form: HTMLFormElement;
  declare config: FetchItConfig;
  declare request: Request;
  // The data of the submission in progress or of the last one.
  formData: FormData | undefined = undefined;
  declare preserveFormMessagesOnReset: boolean;
  declare disabledBefore: Element[];
  declare pending: boolean;
  declare captcha: Captcha | null;
  // The proof of work for the current token, started ahead; a new token stops it.
  declare work?: { token: string; solution: Promise<string>; stop: AbortController };
  // Removes the listeners of the form when the instance is destroyed: a form
  // put back on the page later gets a new instance and must not be sent twice.
  readonly listening = new AbortController();
  // Set by destroy(): what the instance still has running ends quietly.
  destroyed = false;
  // The exchange of the token of the page for a fresh one (config.freshToken),
  // started on the first focus or submission.
  tokenExchange?: Promise<void> = undefined;
  // Date.now() from which the server takes the fresh token as filled in:
  // min_time counts from the exchange.
  freshTokenReadyAt = 0;
  // The state of the submission, kept also with formState off
  // (setSubmissionState()).
  submissionState: 'sending' | 'success' | 'error' | null = null;
  // The key of a submission that got no FetchIt answer (config.retries) and
  // its data (fingerprint()): the form sent again with the same data carries
  // it, so the server does not process it twice. A change of the form, a
  // reset or an answer forgets it.
  unanswered: { key: string; data: string | undefined } | undefined = undefined;

  constructor (form: unknown, config: FetchItConfig) {
    if (!(form instanceof HTMLFormElement)) {
      throw new Error('FetchIt: the element is not a form');
    }

    // One instance per form: a new one replaces the old.
    FetchIt.instances.get(form)?.destroy();
    this.form = form;
    this.config = config;
    // A form put back while it was sent, or a copy of one, may still be
    // marked as sent; an outcome stays, as its message does.
    if (form.getAttribute('data-fetchit-state') === 'sending' || form.hasAttribute('aria-busy')) {
      this.showSubmissionState(null);
    }

    this.request = new Request(this.config.actionUrl, {
      method: 'post',
      credentials: 'same-origin',
      headers: {
        'Accept': 'application/json',
        'X-FetchIt-Action': this.config.action,
      },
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
  hideTrap () {
    const trap = this.form.querySelector('input[name^="fetchit_"][tabindex="-1"]')?.closest<HTMLElement>('div[aria-hidden]');
    const style = trap?.getAttribute('style');
    if (trap && style) {
      trap.style.cssText = style;
    }
  }

  prepareEvents() {
    const signal = this.listening.signal;

    this.form.addEventListener('submit', async event => {
      // A browser that does not know the signal option keeps the listeners
      // of a destroyed instance; the one that sends is guarded, the others
      // clear errors and messages and fire the reset event once more. They
      // leave the state of the form to a new instance (setSubmissionState()).
      if (FetchIt.instances.get(this.form) !== this) {
        return;
      }
      event.preventDefault();

      // requestSubmit() works on disabled buttons too: one request at a time.
      if (this.pending) {
        return;
      }

      const formData = submittedData(this.form, event.submitter as HTMLButtonElement | HTMLInputElement | null | undefined);
      // Before the listeners of fetchit:before add to it, as they may add
      // something new each time.
      const data = fingerprint(formData);
      formData.set('pageId', String(this.config.pageId));
      this.formData = formData;
      // To tell later whether the visitor has moved on (focusFirstError()).
      const focused = document.activeElement;

      this.clearErrors();
      this.clearFormMessages();

      FetchIt.notify('before');

      if (!dispatch('fetchit:before', { form: this.form, formData, fetchit: this })) {
        return;
      }

      // After the listeners: they may add files or make them smaller.
      if (this.isTooLarge(formData)) {
        this.failRequest(new TooLargeError(), formData);
        return;
      }

      this.pending = true;
      this.disableFields();
      this.showSubmissionState('sending');

      // Set once the visitor has seen the outcome; a later error is only logged.
      let shown = false;
      // Set when the page is left for the redirect of the answer: the form
      // stays disabled, so it is not sent twice meanwhile.
      let leaving = false;
      let response: FetchItResponse | undefined;
      let redirect: string | undefined;

      try {
        try {
          const answer = await this.send(formData, data);
          if (answer === undefined) {
            return;
          }
          response = answer.response;
          redirect = answer.redirect;
        } catch (error) {
          this.failRequest(error, formData);
          return;
        }

        // Before fetchit:after, fetchit:error and fetchit:success, so the
        // state holds when a listener cancels them.
        this.showSubmissionState(response.success ? 'success' : 'error');

        FetchIt.notify('after', response.message);

        if (!dispatch('fetchit:after', { form: this.form, formData, response, fetchit: this })) {
          return;
        }

        if (!response.success) {
          FetchIt.notify('error', response.message);

          if (!dispatch('fetchit:error', { form: this.form, formData, response, fetchit: this })) {
            return;
          }

          for (const [ name, message ] of Object.entries(response.data)) {
            if (!FetchIt.hasErrorMessage(message)) {
              continue;
            }

            this.setError(name, message);
          }

          this.setFormMessage('validation', response.message);
          shown = true;

          return;
        }

        this.clearErrors();
        this.setFormMessage('success', response.message);
        shown = true;
        FetchIt.notify('success', response.message);

        // Cancelling it keeps the fields, skips the reCAPTCHA reset and stays
        // on the page.
        if (!dispatch('fetchit:success', { form: this.form, formData, response, fetchit: this, ...(redirect ? { redirect } : {}) })) {
          return;
        }

        // A reCAPTCHA v2 widget the site added itself; FetchIt's own captcha
        // resets below.
        if (this.config.captcha?.provider !== 'recaptcha') {
          try {
            window.grecaptcha?.reset?.();
          } catch (error) {
            console.error(error);
          }
        }

        if (this.config.clearFieldsOnSuccess) {
          this.preserveFormMessagesOnReset = true;
          this.form.reset();
          this.preserveFormMessagesOnReset = false;
        }

        if (redirect) {
          try {
            leaving = this.navigate(redirect);
            if (leaving) {
              // Back from the redirect may restore this page from the
              // bfcache as it was left: give the form back.
              const restore = (pageEvent: PageTransitionEvent) => {
                if (pageEvent.persisted) {
                  window.removeEventListener('pageshow', restore);
                  this.enableFields();
                  this.pending = false;
                  this.captcha?.reset();
                }
              };
              window.addEventListener('pageshow', restore, { signal: this.listening.signal });
            }
          } catch (error) {
            console.error('FetchIt: navigate() threw; the visitor stays on the page', error);
          }
        }
      } catch (error) {
        // After the server accepted the form, "could not send" would make
        // the visitor send it again.
        if (shown || response?.success) {
          console.error(error);
        } else {
          this.failRequest(error, formData);
        }
      } finally {
        // Still sending here means the submission ended with no answer for
        // the visitor (the form was taken off the page): drop the state.
        if (this.submissionState === 'sending') {
          this.showSubmissionState(null);
        }
        if (!leaving) {
          this.enableFields();
          this.pending = false;
          // A captcha answer is good for one check.
          this.captcha?.reset();
        }
        // The errors are at the fields. Only now: a disabled field takes no
        // focus.
        if (shown && !response?.success) {
          this.focusFirstError(focused);
        }
      }
    }, { signal });

    this.form.addEventListener('reset', () => {
      this.unanswered = undefined;
      dispatch('fetchit:reset', { form: this.form, fetchit: this }, false);
      this.clearErrors();
      if (!this.preserveFormMessagesOnReset) {
        this.clearFormMessages();
        // A reset while the form is sent keeps sending: the answer sets the
        // state.
        if (!this.pending) {
          this.showSubmissionState(null);
        }
      }
      FetchIt.notify('reset');
    }, { signal });

    ['change', 'input'].forEach(eventName => {
      this.form.addEventListener(eventName, ({ target }) => {
        this.unanswered = undefined;
        this.clearError((target as Element).getAttribute('name'));
      }, { signal });
    });

    // The visitor started on the form: get a fresh token when the page comes
    // from a full-page cache (the proof of work is then solved for it),
    // otherwise solve the proof of work ahead.
    this.form.addEventListener('focusin', () => {
      if (this.config.freshToken) {
        this.awaitFreshToken().catch(error => console.error(error));
      } else {
        this.solveAhead();
      }
    }, { once: true, signal });
  }

  /**
   * The form is gone: forget it, remove its listeners, stop the proof of
   * work, remove the captcha widget. A submission waiting for the proof of
   * work or the captcha ends without a message; an answer already on its
   * way is handled as usual, but starts no new proof of work.
   */
  destroy () {
    if (FetchIt.instances.get(this.form) !== this) {
      return;
    }
    this.destroyed = true;
    FetchIt.instances.delete(this.form);
    this.listening.abort();
    const index = FetchIt.forms.indexOf(this.form);
    if (index !== -1) {
      FetchIt.forms.splice(index, 1);
    }
    this.work?.stop.abort();
    this.work = undefined;
    this.unanswered = undefined;
    this.captcha?.destroy();
  }

  /**
   * The request failed (network error), the body was not a FetchIt answer
   * (a PHP error page, HTML after a redirect, JSON from a firewall),
   * handling the answer threw, the captcha gave no answer to send, or the
   * data is too large to send: tell the visitor instead of failing
   * silently. An HTTP error status with a FetchIt answer goes the normal
   * way.
   */
  failRequest (error: unknown, formData: FormData) {
    // A form taken off the page while it was being sent (a modal closed)
    // tells nobody: destroy() stopped its proof of work or captcha.
    if (this.destroyed) {
      return;
    }
    this.showSubmissionState('error');
    console.error(error);

    const message = (error instanceof CaptchaError && this.config.captchaErrorMessage)
      || (error instanceof TimeoutError && this.config.timeoutMessage)
      || (error instanceof TooLargeError && this.config.tooLargeMessage)
      || this.config.requestErrorMessage
      || FetchIt.defaultRequestErrorMessage;
    FetchIt.notify('error', message);

    if (!dispatch('fetchit:error', { form: this.form, formData, response: null, error, fetchit: this })) {
      return;
    }

    this.setFormMessage('validation', message);
  }

  /**
   * Whether the data is over the limits of PHP: all of it against
   * config.maxSize, each file against config.maxFileSize. Only the values
   * count, a little less than the request, so data within post_max_size is
   * never stopped by maxSize. PHP would take a form with a file over
   * upload_max_filesize, but without the contents of the file.
   */
  isTooLarge (formData: FormData): boolean {
    const maxSize = this.config.maxSize || Infinity;
    const maxFileSize = this.config.maxFileSize || Infinity;
    let total = 0;
    let fileTooLarge = false;
    formData.forEach(value => {
      const size = typeof value === 'string' ? new Blob([value]).size : value.size;
      total += size;
      fileTooLarge ||= typeof value !== 'string' && size > maxFileSize;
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
  async send (formData: FormData, data?: string): Promise<{ response: FetchItResponse; redirect: string | undefined } | undefined> {
    if (this.config.freshToken) {
      await this.awaitFreshToken();
      const token = this.currentToken();
      if (token) {
        formData.set(FetchIt.tokenField, token);
      }
      await this.untilReady();
      if (this.destroyed) {
        return undefined;
      }
    }
    await this.protectSubmission(formData);

    const retries = Math.min(Math.max(Math.floor(Number(this.config.retries) || 0), 0), 5);
    const unanswered = this.unanswered;
    const submission = retries > 0 ? (data !== undefined && unanswered?.data === data ? unanswered.key : submissionKey()) : '';
    this.unanswered = undefined;
    for (let attempt = 0; ; attempt++) {
      let failure: unknown;
      try {
        const sent = await this.attempt(formData, submission);
        if (sent === undefined) {
          return undefined;
        }
        const query = sent.query;
        const pending = query.headers?.get('X-FetchIt-Refused') === 'pending';
        let body: unknown;
        try {
          body = await sent.read();
        } catch (error) {
          if (error instanceof NoAnswer || !unavailable.includes(query.status)) {
            throw error;
          }
          failure = error;
        }
        if (failure === undefined) {
          if (!FetchIt.isResponse(body)) {
            failure = new Error(`FetchIt: unexpected answer from ${query.url || this.config.actionUrl} (HTTP ${query.status})`);
            if (!unavailable.includes(query.status)) {
              throw failure;
            }
          } else if (!pending || attempt >= retries) {
            const redirect = typeof body.redirect === 'string' && body.redirect !== '' ? body.redirect : undefined;
            if (pending && submission) {
              this.unanswered = { key: submission, data };
            }
            return { response: toResponse(body), redirect };
          } else {
            failure = new Error('FetchIt: the form is still processed');
          }
        }
      } catch (error) {
        if (!(error instanceof NoAnswer)) {
          throw error;
        }
        failure = error.error;
      }

      // A form taken off the page tells nobody, as failRequest() does.
      if (this.destroyed) {
        return undefined;
      }
      if (attempt >= retries || !dispatch('fetchit:retry', { form: this.form, formData, attempt: attempt + 1, error: failure, fetchit: this })) {
        if (submission) {
          this.unanswered = { key: submission, data };
        }
        throw failure;
      }
      await new Promise(resolve => setTimeout(resolve, Math.min(1000 * 2 ** attempt, 8000)));
      if (this.destroyed) {
        return undefined;
      }
      // The server may have sent a new token (a pending answer does): the
      // retry needs it, with its proof of work. The captcha is not asked
      // again: the retry carries the answer of the first attempt, which the
      // server checks only when it has not got the submission yet.
      const token = this.currentToken();
      if (token && token !== formData.get(FetchIt.tokenField)) {
        formData.set(FetchIt.tokenField, token);
        if (this.config.pow) {
          formData.set(FetchIt.powField, await this.solution(token));
        }
        if (this.destroyed) {
          return undefined;
        }
      }
    }
  }

  /**
   * One attempt: the request and, when the server refused a stale token
   * or asked for more proof of work, once more with the new token.
   * Undefined when the form was destroyed meanwhile.
   */
  async attempt (formData: FormData, submission: string): Promise<Sent | undefined> {
    let sent = await this.post(formData, submission);
    let query = sent.query;
    let next = query.headers?.get('X-FetchIt-Token');
    this.updateToken(next);
    const refused = query.headers?.get('X-FetchIt-Refused');
    const bits = Number(query.headers?.get('X-FetchIt-Pow') ?? 0);
    // A page from a cache, or open for long, holds a used or expired
    // token, or asks for less proof of work than the server now does:
    // send once more with the new token instead of showing it. The
    // captcha answer was not checked yet (FetchItGuard checks it last).
    if (next && (refused === 'token' || (refused === 'pow' && bits > (this.config.pow ?? 0)))) {
      // Its body is not read.
      sent.done();
      if (refused === 'pow') {
        this.config.pow = bits;
      }
      // With a full-page cache the next token of a used or expired
      // one is timed now: wait the fill time the server asks for.
      if (refused === 'token') {
        await until(readyAt(Number(query.headers?.get('X-FetchIt-Min-Time') ?? 0)));
        if (this.destroyed) {
          return undefined;
        }
      }
      formData.set(FetchIt.tokenField, next);
      if (this.config.pow) {
        formData.set(FetchIt.powField, await this.solution(next));
      }
      sent = await this.post(formData, submission);
      query = sent.query;
      next = query.headers?.get('X-FetchIt-Token');
      this.updateToken(next);
    }
    if (refused === 'captcha' && !this.config.captcha) {
      console.warn('FetchIt: the server asks for a captcha this page does not have; the page may come from a cache made before the captcha was turned on');
    }
    return sent;
  }

  /**
   * POST the form, one with files through upload(). Without a key and a
   * timeout exactly as before; with them the X-FetchIt-Submission header
   * and an abort after config.timeout, which also covers reading the body.
   * A rejection, or a body read stopped by the timeout or a dropped
   * connection, becomes a NoAnswer.
   */
  async post (formData: FormData, submission: string): Promise<Sent> {
    const timeout = Math.max(Number(this.config.timeout) || 0, 0);
    const init: RequestInit = { method: 'post', body: formData };
    if (submission) {
      const headers = new Headers(this.request.headers);
      headers.set('X-FetchIt-Submission', submission);
      init.headers = headers;
    }
    let timer: ReturnType<typeof setTimeout> | undefined;
    let timedOut = false;
    if (timeout > 0) {
      const stop = new AbortController();
      init.signal = stop.signal;
      timer = setTimeout(() => {
        timedOut = true;
        stop.abort();
      }, timeout * 1000);
    }
    const done = () => clearTimeout(timer);
    let query: Answer;
    try {
      query = await (hasFiles(formData) ? this.upload(formData, init) : fetch(this.request, init));
    } catch (error) {
      done();
      throw new NoAnswer(timedOut ? new TimeoutError(timeout) : error);
    }
    const read = async (): Promise<unknown> => {
      try {
        return await query.json();
      } catch (error) {
        if (timedOut) {
          throw new NoAnswer(new TimeoutError(timeout));
        }
        // The connection dropped while the body came; a body that is not
        // JSON (a SyntaxError) is an answer.
        throw error instanceof TypeError ? new NoAnswer(error) : error;
      } finally {
        done();
      }
    };
    return { query, read, done };
  }

  /**
   * fetch() of a form with files through XMLHttpRequest: fetch() does not
   * tell how much of the body is sent (fetchit:progress). It resolves when
   * the whole answer came, so a connection dropped in the middle of the
   * answer rejects too and the new token in its headers is lost: the next
   * submission is refused and sent once more by attempt(). An abort rejects
   * as a failed connection does; post() tells a timeout apart.
   */
  upload (formData: FormData, init: RequestInit): Promise<Answer> {
    return new Promise((resolve, reject) => {
      const xhr = new XMLHttpRequest();
      xhr.open('POST', this.request.url);
      xhr.responseType = 'arraybuffer';
      new Headers(init.headers ?? this.request.headers).forEach((value, name) => xhr.setRequestHeader(name, value));
      xhr.upload.onprogress = ({ loaded, total }) => {
        // A form taken off the page tells nobody, as failRequest() does.
        if (!this.destroyed) {
          dispatch('fetchit:progress', { form: this.form, formData, loaded, total, fetchit: this }, false);
        }
      };
      xhr.onload = () => resolve({
        status: xhr.status,
        url: xhr.responseURL,
        headers: { get: name => xhr.getResponseHeader(name) },
        json: () => new Response(xhr.response).json(),
      });
      // Chromium fires timeout, with no xhr.timeout set, when the network
      // stack gives up on a dead connection.
      xhr.onerror = xhr.onabort = xhr.ontimeout = ({ type }) => reject(new TypeError(`FetchIt: could not send the form to ${this.request.url} (${type})`));
      init.signal?.addEventListener('abort', () => xhr.abort());
      xhr.send(formData);
    });
  }

  /**
   * Add the solution of the proof of work and the captcha's answer.
   */
  async protectSubmission (formData: FormData) {
    if (this.config.pow) {
      const token = String(formData.get(FetchIt.tokenField) ?? '');
      formData.set(FetchIt.powField, await this.solution(token));
    }
    await this.captcha?.answer(formData);
  }

  /**
   * The solution of the proof of work for a token, started once; solving
   * for another token stops it.
   */
  solution (token: string): Promise<string> {
    if (this.work?.token !== token) {
      this.work?.stop.abort();
      const stop = new AbortController();
      const solution = solve(token, this.config.pow ?? 0, stop.signal);
      const work = { token, solution, stop };
      this.work = work;
      // A failed solution is not kept: the next submission tries again.
      solution.catch(() => {
        if (this.work === work) {
          this.work = undefined;
        }
      });
    }
    return this.work.solution;
  }

  /**
   * Start solving for the token of the form, so the solution is ready by the
   * time the visitor sends it.
   */
  solveAhead () {
    if (this.destroyed) {
      return;
    }
    const token = this.currentToken();
    if (this.config.pow && token) {
      this.solution(token).catch(error => {
        // Stopped for a newer token: nothing went wrong.
        if (this.work?.token === token) {
          console.error(error);
        }
      });
    }
  }

  /**
   * Exchange the token of the page for a fresh one, once: a page from a
   * full-page cache holds a token many visitors got.
   */
  awaitFreshToken (): Promise<void> {
    this.tokenExchange ??= this.exchangeToken();
    return this.tokenExchange;
  }

  /**
   * Ask the server for a fresh token (FetchItGuard::exchange()). A failed
   * exchange keeps the token of the page: the retry after a refusal still
   * covers it. destroy() stops it quietly.
   */
  async exchangeToken (): Promise<void> {
    const token = this.currentToken();
    let fresh: string | null | undefined;
    if (token) {
      const body = new FormData();
      body.set(FetchIt.tokenField, token);
      // action.php reads the settings of the context of the page.
      body.set('pageId', String(this.config.pageId));
      try {
        const answer = await fetch(this.config.actionUrl, {
          method: 'post',
          credentials: 'same-origin',
          headers: { 'X-FetchIt-Action': this.config.action, 'X-FetchIt-Exchange': '1' },
          body,
          signal: this.listening.signal,
        });
        fresh = answer.headers?.get('X-FetchIt-Token');
        if (fresh) {
          const bits = Number(answer.headers.get('X-FetchIt-Pow') ?? 0);
          if (bits > (this.config.pow ?? 0)) {
            this.config.pow = bits;
          }
          const minTime = Number(answer.headers.get('X-FetchIt-Min-Time') ?? 0);
          this.freshTokenReadyAt = readyAt(minTime);
        } else if (!this.destroyed) {
          console.warn(`FetchIt: no fresh token (${answer.headers?.get('X-FetchIt-Refused') ?? `HTTP ${answer.status}`}); the form keeps the token of the page`);
        }
      } catch (error) {
        if (!this.destroyed) {
          console.warn('FetchIt: could not get a fresh token; the form keeps the token of the page', error);
        }
      }
    }
    if (this.destroyed) {
      return;
    }
    if (fresh) {
      this.updateToken(fresh);
    } else {
      this.solveAhead();
    }
  }

  /**
   * Wait until the fill time of the server has passed since the exchange.
   */
  async untilReady (): Promise<void> {
    await until(this.freshTokenReadyAt);
  }

  /**
   * The token in the form now.
   */
  currentToken (): string | undefined {
    return this.form.querySelector<HTMLInputElement>(`input[name="${FetchIt.tokenField}"]`)?.value;
  }

  /**
   * The protection token is single-use: every answer brings the next one.
   * The value attribute changes too, so a form reset keeps it.
   */
  updateToken (token: string | null | undefined) {
    if (!token) {
      return;
    }
    this.form.querySelectorAll<HTMLInputElement>(`input[name="${FetchIt.tokenField}"]`).forEach(input => {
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
  setSubmissionState (state: 'sending' | 'success' | 'error' | null) {
    if (this.destroyed && FetchIt.instances.has(this.form)) {
      return;
    }
    this.submissionState = state;
    if (this.config.formState !== false) {
      if (state) {
        this.form.setAttribute('data-fetchit-state', state);
      } else {
        this.form.removeAttribute('data-fetchit-state');
      }
    }
    if (this.config.ariaBusy !== false) {
      if (state === 'sending') {
        this.form.setAttribute('aria-busy', 'true');
      } else {
        this.form.removeAttribute('aria-busy');
      }
    }
  }

  /**
   * setSubmissionState() for the submission: one a class of the site made
   * that throws is logged; it must not keep the form from being sent.
   */
  showSubmissionState (state: 'sending' | 'success' | 'error' | null) {
    try {
      this.setSubmissionState(state);
    } catch (error) {
      console.error('FetchIt: setSubmissionState() threw; the form does not show its state', error);
    }
  }

  /**
   * Go to the page of a successful answer: an http(s) address only,
   * relative ones against the page. True when the page is left (a change of
   * the hash of the same page is not leaving).
   */
  navigate (url: string): boolean {
    let target: URL;
    try {
      target = new URL(url, window.location.href);
    } catch {
      console.error(`FetchIt: the redirect ${url} is not an address; the visitor stays on the page`);
      return false;
    }
    if (target.protocol !== 'http:' && target.protocol !== 'https:') {
      console.error(`FetchIt: the redirect ${url} is not an http(s) address; the visitor stays on the page`);
      return false;
    }
    const here = new URL(window.location.href);
    const sameDocument = target.hash !== '' && target.href.split('#')[0] === here.href.split('#')[0];
    window.location.assign(target.href);
    return !sameDocument;
  }

  /**
   * Give the messages of the form a role for screen readers, unless they
   * have one of their own. A message hidden with display: none becomes a live
   * region only together with its text: an alert is usually announced then, a
   * status not always.
   */
  setMessageRoles () {
    this.form.querySelectorAll('[data-success]:not([role])').forEach(element => element.setAttribute('role', 'status'));
    this.form.querySelectorAll('[data-validation-error]:not([role])').forEach(element => element.setAttribute('role', 'alert'));
  }

  /**
   * Focus the first invalid field that takes the focus: a hidden one does
   * not (config.focusError; a config without it, from a page cached by an
   * earlier version, has it on). Focus that left the form since the
   * submission stays: the visitor went elsewhere, or a dialog with the
   * message took it. focused is the element that had it at the submission.
   */
  focusFirstError (focused: Element | null) {
    const active = document.activeElement;
    if (this.config.focusError === false
      || (active && active !== focused && active !== document.body && !this.form.contains(active))) {
      return;
    }
    this.elements
      .filter(field => field.getAttribute('aria-invalid') === 'true')
      .some(field => {
        const before = document.activeElement;
        (field as HTMLElement).focus();
        // Select2 passes the focus of its select on to its own element.
        return document.activeElement === field || document.activeElement !== before;
      });
  }

  clearErrors () {
    this.fields.forEach(field => this.clearError(field.getAttribute('name')));
  }

  clearError (name: string | null) {
    const fields = this.getFields(name);
    fields.forEach(field => {
      if (this.inputInvalidClasses) {
        field.classList.remove(...this.inputInvalidClasses);
      }
      field.removeAttribute('aria-invalid');
    });

    const errors = this.getErrors(name);
    errors.forEach(error => {
      fields.forEach(field => FetchIt.unlink(field, error.id));
      error.style.display = 'none'
      error.innerHTML = ''
    });

    const customErrors = this.getCustomErrors(name);
    if (this.customInvalidClasses) {
      customErrors.forEach(({ classList }) => classList.remove(...this.customInvalidClasses));
    }

    return {
      fields,
      errors,
      customErrors,
    };
  }

  setError (name: string, message: unknown = '') {
    if (!FetchIt.hasErrorMessage(message)) {
      return;
    }

    const fields = this.getFields(name);
    fields.forEach(field => {
      if (this.inputInvalidClasses) {
        field.classList.add(...this.inputInvalidClasses);
      }
      field.setAttribute('aria-invalid', 'true');
    });

    if (this.customInvalidClasses) {
      this.getCustomErrors(name).forEach(({ classList }) => classList.add(...this.customInvalidClasses));
    }

    this.getErrors(name).forEach(error => {
      const safeMessage = FetchIt.sanitizeHTML(String(message)).trim();
      error.style.display = '';
      error.textContent = safeMessage;
      error.id ||= FetchIt.newErrorId();
      fields.forEach(field => FetchIt.link(field, error.id));
    });
  }

  clearFormMessages () {
    this.form.querySelectorAll<HTMLElement>('[data-success], [data-validation-error]').forEach(element => {
      element.style.display = 'none';
      element.textContent = '';
    });
  }

  setFormMessage (type: 'success' | 'validation', message: unknown = '') {
    const safeMessage = FetchIt.sanitizeHTML(String(message)).trim();
    if (safeMessage === '') {
      return;
    }

    const showSelector = type === 'success' ? '[data-success]' : '[data-validation-error]';
    const hideSelector = type === 'success' ? '[data-validation-error]' : '[data-success]';

    this.form.querySelectorAll<HTMLElement>(hideSelector).forEach(element => {
      element.style.display = 'none';
      element.textContent = '';
    });

    this.form.querySelectorAll<HTMLElement>(showSelector).forEach(element => {
      element.style.display = '';
      element.textContent = safeMessage;
    });
  }

  enableFields () {
    this.elements
      .filter(field => !this.disabledBefore?.includes(field))
      .forEach(field => field.removeAttribute('disabled'));
  }

  disableFields () {
    this.disabledBefore = this.elements.filter(field => field.hasAttribute('disabled'));
    this.elements.forEach(field => field.setAttribute('disabled', ''));
  }

  getFields (name: string | null): Element[] {
    if (!name) {
      return [];
    }

    const value = FetchIt.escapeAttribute(name);
    return Array.from(this.form.querySelectorAll(`[name="${value}"], [name="${value}[]"]`));
  }

  getErrors (name: string | null): HTMLElement[] {
    if (!name) {
      return [];
    }

    // The server names an array field topics, its input is named topics[].
    const value = FetchIt.escapeAttribute(name.replace(/\[\]$/, ''));
    return Array.from(this.form.querySelectorAll<HTMLElement>(`[data-error="${value}"], [data-error="${value}[]"]`));
  }

  getCustomErrors (name: string | null): Element[] {
    if (!name) {
      return [];
    }

    const value = FetchIt.escapeAttribute(name.replace(/\[\]$/, ''));
    return Array.from(this.form.querySelectorAll(`[data-custom="${value}"], [data-custom="${value}[]"]`));
  }

  get elements (): Element[] {
    return Array.from(this.form.elements);
  }

  get fields (): Element[] {
    return this.elements.filter(({ tagName }) => ['select', 'input', 'textarea'].includes(tagName.toLowerCase()));
  }

  get inputInvalidClasses(): string[] {
    return this.config.inputInvalidClass ? this.config.inputInvalidClass.split(' ') : [];
  }

  get customInvalidClasses(): string[] {
    return this.config.customInvalidClass ? this.config.customInvalidClass.split(' ') : [];
  }

  /**
   * Escape a value for a double-quoted attribute selector: only " and \
   * need it there.
   */
  static escapeAttribute (value: string): string {
    return value.replace(/["\\]/g, '\\$&');
  }

  /**
   * An id no element of the page has, for a [data-error] without one.
   */
  static newErrorId (): string {
    let id: string;
    do {
      id = `fetchit-error-${++FetchIt.lastErrorId}`;
    } while (document.getElementById(id));
    return id;
  }

  /**
   * Link a field to its error through aria-describedby; the other ids there,
   * a hint of the field for example, stay.
   */
  static link (field: Element, id: string) {
    const ids = FetchIt.describedBy(field);
    if (!ids.includes(id)) {
      field.setAttribute('aria-describedby', [...ids, id].join(' '));
      FetchIt.links.set(field, [...FetchIt.links.get(field) ?? [], id]);
    }
  }

  /**
   * Take a link made by link() away. One the site wrote itself stays: a site
   * that shows its errors on its own would not get it back.
   */
  static unlink (field: Element, id: string) {
    const links = FetchIt.links.get(field) ?? [];
    if (!links.includes(id)) {
      return;
    }
    FetchIt.links.set(field, links.filter(other => other !== id));
    const ids = FetchIt.describedBy(field).filter(other => other !== id);
    if (ids.length) {
      field.setAttribute('aria-describedby', ids.join(' '));
    } else {
      field.removeAttribute('aria-describedby');
    }
  }

  static describedBy (field: Element): string[] {
    return (field.getAttribute('aria-describedby') ?? '').split(/\s+/).filter(Boolean);
  }

  /**
   * Call a FetchIt.Message hook. A broken notifier is logged; it must not
   * keep the answer from the form.
   */
  static notify (hook: keyof FetchItMessage, message?: string) {
    try {
      (FetchIt.Message?.[hook] as ((message?: string) => void) | undefined)?.(message);
    } catch (error) {
      console.error(`FetchIt: FetchIt.Message.${hook}() threw; the visitor did not get this notification`, error);
    }
  }

  /**
   * Whether a value looks like a FetchIt answer: an object with a boolean
   * success. The message and the data are not checked.
   */
  static isResponse (value: unknown): value is FetchItAnswer {
    return typeof value === 'object' && value !== null && typeof (value as FetchItAnswer).success === 'boolean';
  }

  static sanitizeHTML (str: string = ''): string {
    return stripTags(str);
  }

  static hasErrorMessage (message: unknown = ''): boolean {
    return FetchIt.sanitizeHTML(String(message)).trim() !== '';
  }

  static createNotifier (options?: FetchItNotifierOptions) {
    return createNotifier(options);
  }

  /**
   * The built-in notifier, when asked for. A FetchIt.Message of the site
   * wins over it; one with neither success nor error (a spinner in before
   * and after) gets the built-in ones.
   */
  static useNotifier (options: FetchItObserveOptions) {
    if (!options.defaultNotifier) {
      return;
    }
    const message = FetchIt.Message;
    if (message === undefined) {
      FetchIt.Message = createNotifier({ closeLabel: options.notifierCloseLabel });
    } else if (!message.success && !message.error) {
      Object.assign(message, createNotifier({ closeLabel: options.notifierCloseLabel }));
    }
  }

  /**
   * Handle the forms of the page and those inserted later, and forget the
   * removed ones: start() or the inline code of the page calls it on
   * DOMContentLoaded.
   */
  static observe (options: FetchItObserveOptions = {}) {
    // Applied on every call (it changes nothing the second time), so a
    // later call with the notifier still turns it on.
    FetchIt.useNotifier(options);
    if (FetchIt.observer) {
      return;
    }
    FetchIt.started = this;
    // Before the forms of the page: one that cannot start must not keep the
    // forms loaded later from being picked up.
    FetchIt.observer = new MutationObserver(records => this.mutated(records));
    FetchIt.observer.observe(document.documentElement, { childList: true, subtree: true });
    this.init(document);
  }

  /**
   * Handle the forms in root, root itself included, that carry their
   * config (or were started by create() on a page cached by FetchIt 4.0)
   * and have no instance yet. A form that cannot start is logged and sent
   * the usual way; the others start all the same.
   */
  static init (root: ParentNode = document) {
    // FetchIt.init() on a site with a class of its own makes instances of
    // that class.
    const Class = this === FetchIt && FetchIt.started ? FetchIt.started : this;
    const selector = 'form[data-fetchit]';
    const forms = Array.from(root.querySelectorAll<HTMLFormElement>(selector));
    if (root instanceof HTMLFormElement && root.matches(selector)) {
      forms.unshift(root);
    }
    forms.forEach(form => {
      if (FetchIt.instances.has(form)) {
        return;
      }
      const config = form.hasAttribute(FetchIt.configAttribute)
        ? FetchIt.readConfig(form)
        : FetchIt.legacy.get(form.getAttribute('data-fetchit') ?? '');
      if (!config) {
        return;
      }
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
  static readConfig (form: HTMLFormElement): FetchItConfig | null {
    let reason = 'it has no action, actionUrl or pageId';
    try {
      const config: unknown = JSON.parse(form.getAttribute(FetchIt.configAttribute) ?? '');
      if (FetchIt.isConfig(config)) {
        if (config.action === form.getAttribute('data-fetchit')) {
          return config;
        }
        reason = 'its action is not the data-fetchit of the form';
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
  static isConfig (value: unknown): value is FetchItConfig {
    if (value === null || typeof value !== 'object') {
      return false;
    }
    const config = value as Record<string, unknown>;
    return typeof config.action === 'string' && config.action !== ''
      && typeof config.actionUrl === 'string'
      && (typeof config.pageId === 'string' || typeof config.pageId === 'number');
  }

  /**
   * Inserted forms get an instance; removed ones are destroyed. The
   * records come after the whole batch of changes, so a form moved within
   * the page is connected again by then and is kept; one put back in a
   * later task (a modal opened again) gets a new instance.
   */
  static mutated (records: MutationRecord[]) {
    const removed: Node[] = [];
    records.forEach(record => {
      record.addedNodes.forEach(node => {
        if (node instanceof Element) {
          this.init(node);
        }
      });
      removed.push(...Array.from(record.removedNodes));
    });
    if (!removed.length) {
      return;
    }
    FetchIt.instances.forEach(instance => {
      const form = instance.form;
      if (!form.isConnected && removed.some(node => node.contains(form))) {
        instance.destroy();
      }
    });
  }

  static create(config: FetchItConfig) {
    FetchIt.useNotifier(config);

    if (!config.action) {
      throw new Error('FetchIt: the config has no action');
    }

    // A page cached by FetchIt 4.0: its forms have no config of their own.
    const selector = `form[data-fetchit="${FetchIt.escapeAttribute(config.action)}"]`;
    const forms = document.querySelectorAll<HTMLFormElement>(selector);
    if (!forms.length) {
      console.warn(`FetchIt: no form matches ${selector}`);
    }

    // Pages cached by 4.0 call create() once per snippet call; identical
    // calls share an action.
    FetchIt.legacy.set(config.action, config);
    forms.forEach(form => FetchIt.instances.get(form) ?? new this(form, config));
    this.observe();
  }
}

window.FetchIt = FetchIt

/**
 * Start the forms of the page with the options in its <meta name="fetchit">,
 * so no inline code is needed, which a Content-Security-Policy may block.
 * Without the tag the inline code of the page starts the forms: a page cached
 * by FetchIt 4.0 never had it, and the code for a class of the site takes it
 * out, as start() does, so the forms are started once.
 */
function start () {
  const meta = document.querySelector<HTMLMetaElement>('meta[name="fetchit"]');
  if (!meta) {
    return;
  }
  meta.remove();
  const name = meta.getAttribute('data-class') || 'FetchIt';
  const Class = name.split('.').reduce<any>((value, key) => value?.[key], window) as typeof FetchIt | undefined;
  if (!Class || (typeof Class.observe !== 'function' && typeof Class.create !== 'function')) {
    // Of App.Forms, App is what window lacks.
    const root = name.split('.')[0];
    console.error(`FetchIt: ${name} is not loaded; check that its script loads and the setting fetchit.frontend.js.classname. Where a Content-Security-Policy blocks inline scripts, the class must be reachable from window: window.${root} = ${root}`);
    return;
  }
  // A class of the site without observe(), or with a create() of its own
  // (FetchIt 4.0): one create() per form key, as the inline code does.
  if (typeof Class.create === 'function' && (typeof Class.observe !== 'function'
    || (Class !== window.FetchIt && Object.prototype.hasOwnProperty.call(Class, 'create')))) {
    const actions = new Set<string>();
    document.querySelectorAll<HTMLFormElement>(`form[${FetchIt.configAttribute}]`).forEach(form => {
      const config = FetchIt.readConfig(form);
      if (!config || actions.has(config.action)) {
        return;
      }
      actions.add(config.action);
      try {
        Class.create(config);
      } catch (error) {
        console.error('FetchIt: could not start the form; it is sent without FetchIt', form, error);
      }
    });
  }
  if (typeof Class.observe === 'function') {
    Class.observe(JSON.parse(meta.content));
  }
}

// After the listeners of the site on document, which may set FetchIt.Message,
// and before those on window, which look for the instances: the capture phase
// of window comes first and adds start() as the last listener on document.
window.addEventListener('DOMContentLoaded', () => document.addEventListener('DOMContentLoaded', start, { once: true }), true);
// A script made async or delayed by an optimizer may miss DOMContentLoaded.
window.addEventListener('load', start);
if (document.readyState === 'complete') {
  start();
}
