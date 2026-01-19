// aiub-portal/assets/js/ajax.js

function getCsrfToken() {
  if (window.CSRF_TOKEN && String(window.CSRF_TOKEN).trim() !== "") return window.CSRF_TOKEN;

  const meta = document.querySelector('meta[name="csrf-token"]');
  if (meta && meta.content) return meta.content;

  const input = document.querySelector('input[name="csrf_token"]');
  if (input && input.value) return input.value;

  return "";
}

async function postJSON(url, data) {
  data = data || {};
  const token = getCsrfToken();
  if (token) data.csrf_token = token;

  const res = await fetch(url, {
    method: "POST",
    credentials: "same-origin",
    headers: {
      "Content-Type": "application/x-www-form-urlencoded",
      "X-CSRF-TOKEN": token
    },
    body: new URLSearchParams(data).toString()
  });

  const text = await res.text();
  try {
    return JSON.parse(text);
  } catch (e) {
    return { ok: false, error: text || "Invalid server response" };
  }
}
async function postFormData(url, formData) {
  const token = getCsrfToken();
  if (token) formData.append("csrf_token", token);

  const res = await fetch(url, {
    method: "POST",
    credentials: "same-origin",
    headers: { "X-CSRF-TOKEN": token },
    body: formData
  });

  const text = await res.text();

  try {
    return JSON.parse(text);
  } catch (e) {
    return { ok: false, error: text || "Invalid server response" };
  }
}

function escapeHtml(str) {
  return String(str)
    .replaceAll('&', '&amp;')
    .replaceAll('<', '&lt;')
    .replaceAll('>', '&gt;')
    .replaceAll('"', '&quot;')
    .replaceAll("'", '&#039;');
}


