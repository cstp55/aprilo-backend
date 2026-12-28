const $ = (id) => document.getElementById(id);

function showStatus(message, type = "ok") {
  const box = $("statusBox");
  box.textContent = message;
  box.className = `status ${type}`;
}

function clearStatus() {
  const box = $("statusBox");
  box.className = "status";
  box.textContent = "";
}

async function getConfig() {
  return new Promise((resolve) => {
    chrome.storage.local.get(["backendUrl", "token"], (res) => {
      resolve({
        backendUrl: (res.backendUrl || "http://127.0.0.1:8000").replace(/\/+$/, ""),
        token: res.token || null,
      });
    });
  });
}

async function saveConfig(data) {
  return new Promise((resolve) => chrome.storage.local.set(data, resolve));
}

/**
 * Runs inside the active recruiter tab ONLY when the user clicks the extension popup.
 * Reads visible DOM text from LinkedIn, Naukri.com, GitHub, or generic profile pages.
 */
function extractVisibleProfileFromPage() {
  const url = window.location.href;
  const host = window.location.hostname.toLowerCase();
  const text = (sel) => document.querySelector(sel)?.textContent?.trim() || "";

  let name = "";
  let title = "";
  let company = "";
  let location = "";
  let email = "";
  let phone = "";
  let skills = [];
  let detectedSource = "linkedin_recruiter";

  if (host.includes("linkedin.com")) {
    detectedSource = "linkedin_recruiter";
    name = text("h1") || document.title.replace(/\s*\|\s*LinkedIn.*$/i, "").trim();
    title =
      text(".text-body-medium.break-words") ||
      text("[data-generated-suggestion-target]") ||
      "";
    location = text(".text-body-small.inline.t-black--light.break-words") || "";
  } else if (host.includes("naukri.com")) {
    detectedSource = "naukri_rms";
    name = text("h1") || text(".name") || document.title.split("-")[0].trim();
    title = text(".designation") || text(".headline") || "";
    company = text(".company") || text(".current-company") || "";
    location = text(".location") || text(".city") || "";
    const skillNodes = document.querySelectorAll(".key-skill, .chip, .tag-li");
    skills = Array.from(skillNodes)
      .map((n) => n.textContent.trim())
      .filter(Boolean)
      .slice(0, 15);
  } else {
    detectedSource = "web_search";
    name = text("h1") || document.title.split(/[-|–]/)[0].trim();
    title = document.querySelector('meta[name="description"]')?.content?.slice(0, 140) || "";
  }

  // Extract visible email / phone if present in main content
  const bodySnippet = (document.body?.innerText || "").slice(0, 8000);
  const emailMatch = bodySnippet.match(/[A-Z0-9._%+-]+@[A-Z0-9.-]+\.[A-Z]{2,}/i);
  if (emailMatch) email = emailMatch[0];
  const phoneMatch = bodySnippet.match(/(?:\+91[\s-]?)?[6-9]\d{9}\b/);
  if (phoneMatch) phone = phoneMatch[0];

  return {
    name,
    title,
    company,
    location,
    email,
    phone,
    skills,
    profile_url: url,
    detectedSource,
  };
}

async function scanActiveTab(sources) {
  try {
    const [tab] = await chrome.tabs.query({ active: true, currentWindow: true });
    if (!tab?.id || !tab.url || tab.url.startsWith("chrome://")) return;

    const results = await chrome.scripting.executeScript({
      target: { tabId: tab.id },
      func: extractVisibleProfileFromPage,
    });

    const profile = results?.[0]?.result;
    if (!profile) return;

    $("candName").value = profile.name || "";
    $("candTitle").value = profile.title || "";
    $("candCompany").value = profile.company || "";
    $("candLocation").value = profile.location || "";
    $("candEmail").value = profile.email || "";
    $("candPhone").value = profile.phone || "";
    $("candSkills").value = (profile.skills || []).join(", ");
    $("candUrl").value = profile.profile_url || tab.url;

    const matchingSource = sources.find(
      (s) => s.provider_key === profile.detectedSource
    );
    if (matchingSource) {
      $("sourceSelect").value = matchingSource.id;
    }
  } catch (err) {
    showStatus("Could not read this tab automatically — you can type details manually.", "err");
  }
}

async function loadSources(backendUrl, token) {
  const res = await fetch(`${backendUrl}/api/v1/hr/sources`, {
    headers: {
      Authorization: `Bearer ${token}`,
      Accept: "application/json",
    },
  });
  if (!res.ok) {
    throw new Error("Session expired or unauthorized.");
  }
  const json = await res.json();
  const sources = (json.data || []).filter(
    (s) => !["internal_pool", "demo_talent_pool"].includes(s.provider_key)
  );

  const select = $("sourceSelect");
  select.innerHTML = "";
  for (const s of sources) {
    const opt = document.createElement("option");
    opt.value = s.id;
    opt.textContent = `${s.display_name} (${s.provider_key})`;
    select.appendChild(opt);
  }
  return sources;
}

async function init() {
  const { backendUrl, token } = await getConfig();
  $("backendUrl").value = backendUrl;

  if (!token) {
    $("loginView").classList.remove("hidden");
    $("captureView").classList.add("hidden");
    $("logoutBtn").classList.add("hidden");
    return;
  }

  try {
    const sources = await loadSources(backendUrl, token);
    $("loginView").classList.add("hidden");
    $("captureView").classList.remove("hidden");
    $("logoutBtn").classList.remove("hidden");
    await scanActiveTab(sources);
  } catch {
    await saveConfig({ token: null });
    $("loginView").classList.remove("hidden");
    $("captureView").classList.add("hidden");
  }
}

$("loginBtn").addEventListener("click", async () => {
  clearStatus();
  const backendUrl = $("backendUrl").value.trim().replace(/\/+$/, "");
  const email = $("loginEmail").value.trim();
  const password = $("loginPassword").value;

  if (!backendUrl || !email || !password) {
    showStatus("Enter backend URL, email, and password.", "err");
    return;
  }

  $("loginBtn").disabled = true;
  try {
    const res = await fetch(`${backendUrl}/api/auth/login`, {
      method: "POST",
      headers: { "Content-Type": "application/json", Accept: "application/json" },
      body: JSON.stringify({ email, password }),
    });
    const data = await res.json();
    if (!res.ok || !data.token) {
      showStatus(data.message || "Invalid credentials.", "err");
      return;
    }
    await saveConfig({ backendUrl, token: data.token });
    await init();
    showStatus("Connected to Aprilo HR.", "ok");
  } catch {
    showStatus("Cannot reach Aprilo backend URL.", "err");
  } finally {
    $("loginBtn").disabled = false;
  }
});

$("logoutBtn").addEventListener("click", async () => {
  await saveConfig({ token: null });
  clearStatus();
  await init();
});

$("rescanBtn").addEventListener("click", async () => {
  clearStatus();
  const { backendUrl, token } = await getConfig();
  if (!token) return;
  const sources = await loadSources(backendUrl, token);
  await scanActiveTab(sources);
});

$("saveBtn").addEventListener("click", async () => {
  clearStatus();
  const { backendUrl, token } = await getConfig();
  const sourceId = $("sourceSelect").value;
  const name = $("candName").value.trim();

  if (!sourceId || !name) {
    showStatus("Candidate name and sourcing channel are required.", "err");
    return;
  }

  const skills = $("candSkills")
    .value.split(",")
    .map((s) => s.trim())
    .filter(Boolean);

  const payload = {
    candidates: [
      {
        name,
        current_title: $("candTitle").value.trim() || null,
        current_company: $("candCompany").value.trim() || null,
        email: $("candEmail").value.trim() || null,
        phone: $("candPhone").value.trim() || null,
        location: $("candLocation").value.trim() || null,
        experience_years: $("candExp").value ? Number($("candExp").value) : null,
        skills,
        profile_url: $("candUrl").value.trim() || null,
      },
    ],
  };

  $("saveBtn").disabled = true;
  try {
    const res = await fetch(`${backendUrl}/api/v1/hr/sources/${sourceId}/ingest`, {
      method: "POST",
      headers: {
        Authorization: `Bearer ${token}`,
        "Content-Type": "application/json",
        Accept: "application/json",
      },
      body: JSON.stringify(payload),
    });
    const json = await res.json();
    if (!res.ok) {
      showStatus(json.message || "Failed to save candidate.", "err");
      return;
    }

    const first = json.data?.results?.[0];
    if (first?.action === "merged") {
      showStatus(
        `Merged with existing candidate (matched by ${first.matched_by}) — 0 duplicates created.`,
        "ok"
      );
    } else {
      showStatus(`Saved "${name}" as a new candidate in Aprilo HR.`, "ok");
    }
  } catch {
    showStatus("Network error while saving candidate.", "err");
  } finally {
    $("saveBtn").disabled = false;
  }
});

init();
