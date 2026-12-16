const API_URL = "api.php";

function showToast(message, type = "success") {
  let container = document.getElementById("toastContainer");
  if (!container) {
    container = document.createElement("div");
    container.id = "toastContainer";
    container.className = "toast-container";
    document.body.appendChild(container);
  }
  const toast = document.createElement("div");
  toast.className = `toast toast-${type}`;
  const icon = document.createElement("span");
  icon.className = "toast-icon";
  icon.textContent = type === "error" ? "!" : "✓";
  const text = document.createElement("span");
  text.textContent = message; // textContent: nama pengguna / pesan server tidak dieksekusi sebagai HTML
  toast.append(icon, text);
  container.appendChild(toast);
  requestAnimationFrame(() => toast.classList.add("show"));
  setTimeout(() => {
    toast.classList.remove("show");
    setTimeout(() => toast.remove(), 250);
  }, 3500);
}

function logoutUser() {
  fetch(`${API_URL}?action=logout`, { method: "POST" }).finally(() => {
    localStorage.removeItem("kostkitaUser");
    localStorage.removeItem("kostkitaLoggedIn");
    sessionStorage.clear();
    showToast("Kamu berhasil keluar dari akun.");
    setTimeout(() => { window.location.href = "index.html"; }, 600);
  });
}

async function updateAuthNavigation() {
  const navActions = document.querySelector(".nav-actions");
  let user = null;
  try { user = JSON.parse(localStorage.getItem("kostkitaUser") || "null"); } catch (_) {}
  try {
    const response = await fetch(`${API_URL}?action=me`, { credentials: "same-origin" });
    const result = await response.json();
    user = result.user || null;
    if (user) localStorage.setItem("kostkitaUser", JSON.stringify(user));
    else {
      localStorage.removeItem("kostkitaUser");
      localStorage.removeItem("kostkitaLoggedIn");
    }
  } catch (_) {
    // Gunakan data lokal hanya jika server sedang tidak dapat dihubungi.
  }
  if (navActions && user) {
    navActions.innerHTML = `<a class="btn-auth" href="riwayat-sewa.html"></a><button type="button" class="btn-logout" id="logoutButton">Keluar</button>`;
    navActions.querySelector(".btn-auth").textContent = user.name || "Pengguna";
    document.getElementById("logoutButton").addEventListener("click", logoutUser);
  } else if (navActions) {
    navActions.innerHTML = `<a class="btn-auth" href="login.html">Masuk / Daftar</a>`;
  }
  document.querySelectorAll('a[href="login.html"], a[href="login-admin.html"]').forEach((link) => {
    if (!user) return;
    link.addEventListener("click", (event) => {
      event.preventDefault();
      showToast("Kamu sudah login. Gunakan tombol Keluar jika ingin berganti akun.", "error");
    });
  });
  return user;
}

function installToastStyles() {
  if (document.getElementById("toastStyles")) return;
  const style = document.createElement("style");
  style.id = "toastStyles";
  style.textContent = `.toast-container{position:fixed;right:24px;bottom:24px;z-index:9999;display:flex;flex-direction:column;gap:10px}.toast{display:flex;align-items:center;gap:10px;min-width:260px;max-width:380px;padding:13px 16px;border-radius:12px;background:#14532d;color:#fff;box-shadow:0 10px 28px rgba(15,23,42,.2);font:600 13px/1.4 Arial,sans-serif;opacity:0;transform:translateY(12px);transition:.25s ease}.toast.show{opacity:1;transform:translateY(0)}.toast-error{background:#b91c1c}.toast-icon{display:grid;place-items:center;width:22px;height:22px;border-radius:50%;background:rgba(255,255,255,.2);font-weight:800}.btn-logout{border:1px solid #dc2626;background:#fff;color:#b91c1c;border-radius:9px;padding:9px 13px;font:700 13px inherit;cursor:pointer}.btn-logout:hover{background:#fef2f2}@media(max-width:600px){.toast-container{right:14px;left:14px;bottom:14px}.toast{min-width:0;max-width:none}}`;
  document.head.appendChild(style);
}

document.addEventListener("DOMContentLoaded", async () => {
  installToastStyles();
  const currentUser = await updateAuthNavigation();
  if (!localStorage.getItem("kostkitaUser")) localStorage.removeItem("kostkitaLoggedIn");
  if (document.getElementById("loginForm") && currentUser) {
    showToast("Kamu sudah login. Silakan logout terlebih dahulu untuk berganti akun.", "error");
    setTimeout(() => { window.location.href = "index.html"; }, 1200);
    return;
  }
  const tabs = document.querySelectorAll("[data-tab]");
  function showTab(name) {
    document
      .getElementById("loginForm")
      ?.classList.toggle("hidden", name !== "login");
    document
      .getElementById("registerForm")
      ?.classList.toggle("hidden", name !== "register");
    tabs.forEach((t) => t.classList.toggle("active", t.dataset.tab === name));
  }
  tabs.forEach((t) =>
    t.addEventListener("click", () => showTab(t.dataset.tab)),
  );
  document.querySelectorAll("[data-switch]").forEach((a) =>
    a.addEventListener("click", (e) => {
      e.preventDefault();
      showTab(a.dataset.switch);
    }),
  );
  document.getElementById("loginForm")?.addEventListener("submit", async (e) => {
    e.preventDefault();
    try {
      const response = await fetch(`${API_URL}?action=login`, { method: "POST", headers: { "Content-Type": "application/json" }, body: JSON.stringify({ email: document.getElementById("loginEmail").value, password: document.getElementById("loginPassword").value, role: document.getElementById("loginRoleInput").value }) });
      const result = await response.json();
      if (!response.ok) return showToast(result.error || "Login gagal", "error");
      localStorage.setItem("kostkitaUser", JSON.stringify(result.user));
      showToast(`Selamat datang, ${result.user.name}!`);
      await new Promise((resolve) => setTimeout(resolve, 500));
      location.href = result.user.role === "Mitra Pemilik" ? "admin.html" : "index.html";
    } catch (_) {
      showToast("Tidak dapat terhubung ke server database.", "error");
    }
  });
  document.getElementById("registerForm")?.addEventListener("submit", async (e) => {
    e.preventDefault();
    try {
      const response = await fetch(`${API_URL}?action=register`, { method: "POST", headers: { "Content-Type": "application/json" }, body: JSON.stringify({ name: document.getElementById("regName").value, email: document.getElementById("regEmail").value, password: document.getElementById("regPassword").value, role: document.getElementById("registerRoleInput").value }) });
      const result = await response.json();
      if (!response.ok) return showToast(result.error || "Pendaftaran gagal", "error");
      localStorage.setItem("kostkitaUser", JSON.stringify(result.user));
      showToast("Akun berhasil dibuat.");
      await new Promise((resolve) => setTimeout(resolve, 500));
      location.href = result.user.role === "Mitra Pemilik" ? "admin.html" : "index.html";
    } catch (_) {
      showToast("Tidak dapat terhubung ke server database.", "error");
    }
  });
  document.getElementById("payForm")?.addEventListener("submit", (e) => {
    e.preventDefault();
    localStorage.setItem("kostkitaPaid", "true");
    showToast("Pembayaran berhasil dikonfirmasi.");
    location.href = "riwayat-sewa.html";
  });
  document.getElementById("adminForm")?.addEventListener("submit", (e) => {
    e.preventDefault();
    const name = document.getElementById("adminName").value,
      loc = document.getElementById("adminLocation").value,
      price = Number(
        document.getElementById("adminPrice").value,
      ).toLocaleString("id-ID");
    const p = document.createElement("p");
    p.className = "muted small";
    p.innerHTML = `${name} · ${loc} · Rp${price} `;
    const b = document.createElement("button");
    b.className = "btn outline";
    b.textContent = "Hapus";
    b.onclick = () => p.remove();
    p.appendChild(b);
    document.getElementById("adminList").appendChild(p);
    e.target.reset();
  });
});

// ---------- Helper bersama untuk halaman publik (kost dari database) ----------
const KK_FACILITIES = { wifi: "WiFi", ac: "AC", "km-dalam": "Kamar Mandi Dalam", parkir: "Parkir Motor", dapur: "Dapur Bersama", kasur: "Kasur", meja: "Meja Belajar", cctv: "CCTV" };
const KK_DEFAULT_PHOTO = "https://images.unsplash.com/photo-1522708323590-d24dbb6b0267?w=900";

function kkEscapeHtml(text) {
  return String(text ?? "").replace(/[&<>"']/g, (c) => ({ "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;", "'": "&#39;" }[c]));
}

function kkRupiah(num) {
  return "Rp" + Number(num || 0).toLocaleString("id-ID");
}

// Ambil daftar kost aktif, atau satu kost kalau id diberikan
async function kkFetchKosts(id) {
  const response = await fetch(`${API_URL}?action=kosts${id ? `&id=${encodeURIComponent(id)}` : ""}`);
  const result = await response.json().catch(() => ({}));
  if (!response.ok) throw new Error(result.error || "Gagal memuat data kost");
  return result.data;
}
