/* Asyntai AI Chatbot settings page for Admin2 (Grav 2). */
(function () {
  var TAG = window.__GRAV_PAGE_TAG || 'grav-asyntai-ai-chatbot--page';
  if (customElements.get(TAG)) { return; }

  var CSS = [
    ':host{display:block;color:var(--foreground)}',
    '.wrap{max-width:820px;padding:8px 0 40px}',
    '.panel{border:1px solid var(--border);background:var(--background);padding:20px 22px;margin:0 0 16px}',
    'h3{margin:0 0 10px;font-size:20px;font-weight:700;letter-spacing:-.02em}',
    'p{margin:0 0 10px;font-size:14px;color:var(--muted-foreground);max-width:94ch}',
    '.state{color:var(--foreground);font-weight:600;font-size:15px}',
    '.dot{display:inline-block;width:8px;height:8px;margin-inline-end:9px;vertical-align:middle;background:#1a7f37}',
    '.btn{display:inline-block;background:#111;color:#fff;border:1px solid #111;padding:10px 20px;font-size:14px;font-weight:600;cursor:pointer;border-radius:0}',
    '.btn:hover{background:#000}',
    'label.check{display:flex;gap:10px;align-items:flex-start;margin:14px 0;font-size:14px;cursor:pointer}',
    'label.check input{margin-top:3px}',
    '.fine{display:block;color:var(--muted-foreground);font-size:12px;margin-top:2px}',
    '.links{display:flex;gap:20px;flex-wrap:wrap;margin-top:10px}',
    '.links a{color:var(--muted-foreground);font-size:14px}',
    '.danger{color:#b32d2e !important}',
    '.alert{border:1px solid var(--border);border-inline-start-width:3px;padding:10px 14px;margin:0 0 16px;font-size:14px}'
  ].join('');

  function fill(text, values) {
    return String(text).replace(/\{(\w+)\}/g, function (all, name) {
      return values && values[name] != null ? values[name] : all;
    });
  }

  function esc(s) {
    return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) {
      return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
    });
  }

  class AsyntaiChatbotPage extends HTMLElement {
    connectedCallback() {
      if (!this.shadowRoot) { this.attachShadow({ mode: 'open' }); }
      this._status = null;
      this._popup = null;
      this._t = {};
      this._render('<div class="panel"><p>&hellip;</p></div>');
      this._load();
    }

    _url(path) {
      return (window.__GRAV_API_SERVER_URL || '') + (window.__GRAV_API_PREFIX || '/api/v1') + path;
    }

    _headers(json) {
      var h = {};
      if (window.__GRAV_API_TOKEN) { h['X-API-Token'] = window.__GRAV_API_TOKEN; }
      if (json) { h['Content-Type'] = 'application/json'; }
      return h;
    }

    async _api(method, path, body) {
      var opts = { method: method, headers: this._headers(!!body) };
      if (body) { opts.body = JSON.stringify(body); }
      var resp = await fetch(this._url(path), opts);
      var parsed = null;
      try { parsed = await resp.json(); } catch (e) { parsed = null; }
      if (!resp.ok) {
        var msg = parsed && (parsed.detail || parsed.message || parsed.title);
        var err = new Error(msg || fill(this._t.REQUEST_FAILED || 'Request failed ({status})', { status: resp.status }));
        err.status = resp.status;
        throw err;
      }
      return parsed ? parsed.data : null;
    }

    _task(task, extra) {
      var body = extra || {};
      body.task = task;
      return this._api('POST', '/asyntai-ai-chatbot/action', body);
    }

    async _load() {
      try {
        this._status = await this._api('GET', '/asyntai-ai-chatbot/status');
        this._t = this._status.t || {};
        this._draw();
        if (this._status.sharing) { this._showSync(); }
      } catch (e) {
        this._render('<div class="panel"><p>' + esc(e.message) + '</p></div>');
      }
    }

    _render(inner) {
      var lang = (this._status && this._status.lang) || 'en';
      var dir = (lang === 'ar' || lang === 'he') ? ' dir="rtl"' : '';
      this.shadowRoot.innerHTML = '<style>' + CSS + '</style><div class="wrap" lang="' + esc(lang) + '"' + dir + '><div class="alert" id="alert" hidden></div>' + inner + '</div>';
    }

    _say(message, ok) {
      var box = this.shadowRoot.getElementById('alert');
      if (!box) { return; }
      box.hidden = false;
      box.style.borderInlineStartColor = ok ? '#1a7f37' : '#b32d2e';
      box.textContent = message;
    }

    _draw() {
      var s = this._status || {};
      var T = this._t;
      if (!s.connected) {
        this._render(
          '<div class="panel"><h3>' + esc(T.CONNECT_TITLE) + '</h3>' +
          '<p>' + esc(T.CONNECT_TEXT) + '</p>' +
          '<label class="check"><input type="checkbox" id="share" checked><span>' + esc(T.SHARE_LABEL) +
          '<span class="fine">' + esc(T.SHARE_FINE) + '</span></span></label>' +
          '<p><button type="button" class="btn" id="connect">' + esc(T.GET_STARTED) + '</button></p></div>'
        );
        var self = this;
        this.shadowRoot.getElementById('connect').addEventListener('click', function () {
          self._connect(self.shadowRoot.getElementById('share').checked);
        });
        return;
      }

      this._render(
        '<div class="panel"><p class="state"><span class="dot"></span>' + esc(T.LIVE) + '</p>' +
        (s.account_email ? '<p>' + esc(fill(T.CONNECTED_AS, { email: s.account_email })) + '</p>' : '') +
        '<label class="check"><input type="checkbox" id="toggle"' + (s.sharing ? ' checked' : '') + '><span>' + esc(T.SHARE_TOGGLE) +
        '<span class="fine" id="sync">' + esc(s.sharing ? T.SYNC_CHECKING : T.SWITCHED_OFF) + '</span></span></label>' +
        '<p class="links"><a href="https://asyntai.com/dashboard" target="_blank" rel="noopener">' + esc(T.OPEN_DASHBOARD) + '</a>' +
        '<a href="https://asyntai.com/dashboard#setup" target="_blank" rel="noopener">' + esc(T.CHANGE_AI) + '</a>' +
        '<a href="#" class="danger" id="disconnect">' + esc(T.DISCONNECT) + '</a></p></div>'
      );
      var me = this;
      this.shadowRoot.getElementById('toggle').addEventListener('change', function (e) { me._toggle(e.target); });
      this.shadowRoot.getElementById('disconnect').addEventListener('click', function (e) { e.preventDefault(); me._disconnect(); });
    }

    // The window opens inside the click, before any network call, or the
    // browser treats it as unrequested and blocks it.
    async _connect(share) {
      this._popup = window.open('about:blank', 'asyntai_connect', 'width=820,height=740,scrollbars=yes,resizable=yes');
      if (!this._popup) { this._say(this._t.POPUP_BLOCKED, false); return; }
      this._say(this._t.PREPARING, true);
      try {
        var data = await this._task('prepare', { share: !!share });
        this._popup.location = data.url;
        this._say(this._t.WAITING, true);
        this._poll(data.state, 0);
      } catch (e) {
        try { this._popup.close(); } catch (x) {}
        this._say(e.message, false);
      }
    }

    async _poll(state, attempt) {
      var me = this;
      if (attempt > 300) { this._say(this._t.TOO_LONG, false); return; }
      try {
        var data = await this._task('poll', { state: state });
        if (data && data.ready) {
          this._say(this._t.SAVING, true);
          await this._task('finish', {});
          window.__GRAV_TOAST && window.__GRAV_TOAST.success(this._t.TOAST_CONNECTED);
          this._load();
          return;
        }
        setTimeout(function () { me._poll(state, attempt + 1); }, 2000);
      } catch (e) {
        if (e.status === 400 || e.status === 408) { this._say(e.message, false); return; }
        setTimeout(function () { me._poll(state, attempt + 1); }, 3000);
      }
    }

    async _toggle(box) {
      var wanted = box.checked;
      if (wanted && !(this._status && this._status.has_token)) {
        // Connected before page sharing existed: Asyntai has no key for this
        // site yet, so the owner signs in once more to hand one over.
        box.checked = false;
        this._connect(true);
        return;
      }
      try {
        var data = await this._task('share', { enabled: wanted });
        if (data && data.needs_connect) { box.checked = false; this._connect(true); return; }
        this._status.sharing = wanted;
        this._say(wanted ? this._t.SHARING_ON : this._t.SHARING_OFF, true);
        var line = this.shadowRoot.getElementById('sync');
        if (line) { line.textContent = wanted ? this._t.READS_DAILY : this._t.SWITCHED_OFF; }
        if (wanted) { this._showSync(); }
      } catch (e) {
        box.checked = !wanted;
        this._say(e.message, false);
      }
    }

    async _showSync(tries) {
      var me = this;
      tries = tries || 0;
      var line = this.shadowRoot.getElementById('sync');
      if (!line) { return; }
      try {
        var data = await this._task('sync', {});
        var s = data && data.sync;
        if (!s) { line.textContent = this._t.NOT_READ_YET; return; }
        if (s.status === 'syncing') {
          line.textContent = this._t.READING_NOW;
          if (tries < 20) { setTimeout(function () { me._showSync(tries + 1); }, 5000); }
          return;
        }
        if (s.status === 'failed') { line.textContent = fill(this._t.READ_FAILED, { error: s.error || this._t.UNKNOWN_ERROR }); return; }
        line.textContent = fill(this._t.PAGES_SHARED, { count: s.count || 0 });
      } catch (e) {
        line.textContent = '';
      }
    }

    async _disconnect() {
      var ok = window.__GRAV_DIALOGS
        ? await window.__GRAV_DIALOGS.confirm({
            title: this._t.DISCONNECT_TITLE,
            message: this._t.DISCONNECT_MESSAGE,
            confirmLabel: this._t.DISCONNECT,
            variant: 'destructive'
          })
        : false;
      if (!ok) { return; }
      try {
        await this._task('disconnect', {});
        this._load();
      } catch (e) {
        this._say(e.message, false);
      }
    }
  }

  customElements.define(TAG, AsyntaiChatbotPage);
})();
