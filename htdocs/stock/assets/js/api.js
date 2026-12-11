/* 呼叫自己的 api/*.php：帶 CSRF、JSON、401 轉登入頁。富果金鑰只在伺服器，不會經過這裡。 */
(function () {
  'use strict';
  const CSRF = document.querySelector('meta[name="csrf-token"]').content;

  async function request(method, path, body) {
    const opts = { method, credentials: 'same-origin', headers: { Accept: 'application/json' } };
    if (method !== 'GET') opts.headers['X-CSRF-Token'] = CSRF;
    if (body !== undefined) {
      opts.headers['Content-Type'] = 'application/json';
      opts.body = JSON.stringify(body);
    }
    let res;
    try {
      res = await fetch('api/' + path, opts);
    } catch (e) {
      throw new Error('連線失敗，請確認 Apache 是否在執行');
    }
    if (res.status === 401) {
      location.href = 'login.php';
      throw new Error('未登入');
    }
    let json;
    try {
      json = await res.json();
    } catch (e) {
      throw new Error(`伺服器回傳格式錯誤（HTTP ${res.status}）`);
    }
    if (!json.ok) throw new Error(json.error || '未知錯誤');
    return json.data;
  }

  window.API = {
    get: (path) => request('GET', path),
    post: (path, body) => request('POST', path, body ?? {}),
    del: (path) => request('DELETE', path),
  };
})();
