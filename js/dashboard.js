/**
 * Dashboard frontend UI (PHP/MySQL backend will provide real data/auth state).
 */
(function () {
  const cfg = window.PROTRADE_CONFIG || {};

  function $(id) { return document.getElementById(id); }
  function esc(str) {
    return String(str ?? "")
      .replace(/&/g, "&amp;")
      .replace(/</g, "&lt;")
      .replace(/>/g, "&gt;")
      .replace(/"/g, "&quot;")
      .replace(/'/g, "&#39;");
  }

  function showDashMessage(text, type) {
    const el = $("dash-message");
    if (!el) return;
    el.textContent = text;
    el.className = "form-message show " + (type || "info");
  }

  
function setLocked(hasSubscription, access = {}) {
    const banner = $("status-banner");
    const icon = $("status-icon");
    const plan = $("status-plan");
    const detail = $("status-detail");
    const renewLabel = $("renew-btn-label");

    if (banner) {
        banner.className = "status-banner " +
            (hasSubscription ? "pro" : "free");
    }

    if (icon) icon.textContent = hasSubscription ? "✓" : "!";

    if (plan) {
        plan.textContent = hasSubscription
            ? "Subscription active"
            : "No active subscription";
    }

    if (detail && !hasSubscription) {
        detail.textContent =
            "Subscribe to unlock VIP signals and bot downloads.";
    }

    if (renewLabel) {
        renewLabel.textContent = hasSubscription
            ? "Manage Plan"
            : "Subscribe Now";
    }

    ["signals", "bots", "community"].forEach(function(name) {
        const unlocked = Boolean(access[name]);

        const lockedEl = $(name + "-locked");
        const contentEl = $(name + "-content");

        if (lockedEl) {
            lockedEl.style.display = unlocked ? "none" : "block";
        }

        if (contentEl) {
            contentEl.style.display = unlocked ? "block" : "none";
        }
    });
}


  function initPlanSelect() {
    const sel = $("renew-plan");
    if (!sel) return;
    const plans = cfg.plans || {};  qBNM,\
    const keys = Object.keys(plans);
    if (keys.length) {
      sel.innerHTML = keys.map((k) => {
        const p = plans[k];
        return `<option value="${esc(k)}">${esc(p.name)} — KES ${Number(p.priceKes).toLocaleString("en-KE")}/${esc(p.interval || "month")}</option>`;
      }).join("");
    }
    const urlPlan = new URLSearchParams(window.location.search).get("plan");
    if (urlPlan && sel.querySelector(`option[value="${urlPlan}"]`)) sel.value = urlPlan;
  }

  function copyText(text) {
    if (navigator.clipboard && navigator.clipboard.writeText) {
      return navigator.clipboard.writeText(text);
    }
    return new Promise(function (resolve, reject) {
      var ta = document.createElement("textarea");
      ta.value = text;
      ta.setAttribute("readonly", "");
      ta.style.position = "fixed";
      ta.style.opacity = "0";
      document.body.appendChild(ta);
      ta.select();
      try { document.execCommand("copy"); resolve(); }
      catch (err) { reject(err); }
    ta.remove();
    });
  }

  // One-tap "✓ Copied" tooltip morph for Entry / SL / TP1 buttons
  function copyLevel(btn) {
    var value = btn.getAttribute("data-copy");
    if (!value && btn.hasAttribute("data-copy-field")) {
      var field = btn.getAttribute("data-copy-field");
      var cell = btn.closest("td") || btn.parentElement;
      var el = cell && cell.querySelector('[data-signal="' + field + '"]');
      if (el) value = el.textContent.trim();
    }
    if (!value) return;

    copyText(value).then(function () {
      var icon = btn.querySelector(".copy-icon");
      var label = btn.querySelector(".copy-label");
      if (icon) icon.textContent = "✓";
      if (label) label.textContent = "Copied";
      else btn.textContent = "✓ Copied";
      btn.classList.add("copied");
      btn.setAttribute("aria-label", "Copied " + value);
      window.clearTimeout(btn._copyTimer);
      btn._copyTimer = window.setTimeout(function () {
        btn.classList.remove("copied");
        if (icon) icon.textContent = "\u29C9";
        if (label) label.textContent = "Copy";
        btn.setAttribute("aria-label", "Copy " + (btn.getAttribute("data-copy-field") || "level"));
      }, 1500);
    }).catch(function () {
      showDashMessage("Could not copy to clipboard.", "error");
    });
  }

  document.addEventListener("click", function (e) {
    var btn = e.target && e.target.closest ? e.target.closest(".copy-level-btn") : null;
    if (btn) {
      e.preventDefault();
      copyLevel(btn);
    }
  });

  window.ProTradeDashboard = { copyLevel: copyLevel };

function displaySignals(signals) {
    const tbody = $("signals-body");
    const template = $("signal-row-template");

    if (!tbody || !template) return;

    tbody.innerHTML = "";

    if (!signals || signals.length === 0) {
        tbody.innerHTML =
            '<tr><td colspan="7" class="empty-state">' +
            'No trading signals available.' +
            '</td></tr>';

        return;
    }

    signals.forEach(function(signal) {
        const row = template.content.cloneNode(true);

        const values = {
            pair: signal.trading_pair,
            direction: signal.direction,
            entry: signal.entry_price,
            sl: signal.stop_loss,
            tp1: signal.take_profit,
            status: signal.status,
            time: signal.created_at
        };

        Object.keys(values).forEach(function(key) {
            const element = row.querySelector(
                '[data-signal="' + key + '"]'
            );

            if (element) {
                element.textContent = values[key] ?? "";
            }
        });

        tbody.appendChild(row);
    });
}

function displayBots(bots) {
    const container = $("bots-list");

    if (!container) return;

    container.innerHTML = "";

    if (!bots || bots.length === 0) {
        container.innerHTML =
            '<div class="empty-state">No Forex bots available.</div>';

        return;
    }

    bots.forEach(function(bot) {
        const card = document.createElement("div");

        card.className = "bot-item";

        const name = document.createElement("h3");
        name.textContent = bot.bot_name;

        const description = document.createElement("p");
        description.textContent = bot.description;

        const platform = document.createElement("p");
        platform.textContent = "Platform: " + bot.platform;

        const version = document.createElement("p");
        version.textContent = "Version: " + bot.version;

        const download = document.createElement("button");
download.type = "button";
download.className = "btn btn-outline btn-sm";
download.textContent = "Download Bot";

download.addEventListener("click", async function () {
    download.disabled = true;
    download.textContent = "Preparing download...";

    try {
        const response = await fetch(
            "backend/dashboard/download-bot.php?bot_id=" +
            encodeURIComponent(bot.bot_id),
            {
                method: "GET",
                credentials: "same-origin"
            }
        );

        const contentType = response.headers.get("content-type") || "";

        if (!response.ok) {
            let message = "Unable to download this bot.";

            if (contentType.includes("application/json")) {
                const result = await response.json();
                message = result.message || message;
            }

            throw new Error(message);
        }

        const fileBlob = await response.blob();
        const fileUrl = URL.createObjectURL(fileBlob);

        const link = document.createElement("a");
        link.href = fileUrl;
        link.download = bot.bot_name || "forex-bot";
        document.body.appendChild(link);
        link.click();
        link.remove();

        URL.revokeObjectURL(fileUrl);

    } catch (error) {
        console.error("Bot download error:", error);
        showDashMessage(error.message, "error");

    } finally {
        download.disabled = false;
        download.textContent = "Download Bot";
    }
});

        card.appendChild(name);
        card.appendChild(description);
        card.appendChild(platform);
        card.appendChild(version);
        card.appendChild(download);

        container.appendChild(card);
    });
}

  document.addEventListener("DOMContentLoaded", function () {
    const page = document.body.getAttribute("data-page");
    if (page !== "dashboard") return;

    initPlanSelect();

    // Default UI state (backend should replace with real session/subscription state).
    // Load real dashboard information from PHP
async function loadDashboardData() {
    try {
        const response = await fetch("backend/dashboard/data.php", {
            method: "GET",
            credentials: "same-origin",
            headers: {
                "Accept": "application/json"
            }
        });

        const data = await response.json();

        if (!response.ok || !data.success) {
            if (response.status === 401) {
                window.location.href = "login.php";
                return;
            }

            throw new Error(data.message || "Unable to load dashboard.");
        }

        // Subscription information
        const subscription = data.subscription;

        setLocked(boolean(!subscription),data,access);

        if (subscription) {
            $("status-plan").textContent = subscription.plan_name;

            $("status-detail").textContent =
                "Your subscription expires on " + subscription.end_date;
        }

        // Load signals
        if (data.access.signals) {
            displaySignals(data.signals);
        }

        // Load Forex bots
        if (data.access.bots) {
            displayBots(data.bots);
        }

    } catch (error) {
        console.error("Dashboard error:", error);

        showDashMessage(
            "Unable to load dashboard information. Please refresh.",
            "error"
        );
    }
}

// Initial dashboard load
loadDashboardData();

const renewBtn = $("renew-btn");

if (renewBtn) {
    renewBtn.addEventListener("click", function () {
        showDashMessage(
            "Subscription checkout will be connected in the payment phase.",
            "info"
        );
    });
}

    const refreshBtn = $("refresh-dashboard-btn");
    if (refreshBtn) {
      refreshBtn.addEventListener("click", function () {
        window.location.reload();
      });
    }

    // Hydrate support/community links from config
    const mail = (cfg.supportEmail || "support@tradingprohub.co.ke");
    document.querySelectorAll("[data-support-mailto]").forEach((a) => { a.href = "mailto:" + mail; });
    document.querySelectorAll("[data-support-email]").forEach((a) => { a.textContent = mail; a.href = "mailto:" + mail; });
    document.querySelectorAll("[data-whatsapp-link]").forEach((a) => { a.href = cfg.whatsappLink || "#"; });
    document.querySelectorAll("[data-telegram-link]").forEach((a) => { a.href = cfg.telegramLink || "#"; });
  });
})();
