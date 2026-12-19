/* Home page: natural-language product search (AI with keyword fallback). */
(function () {
  var form = document.getElementById("search-form");
  if (!form) return;

  var input = document.getElementById("q");
  var button = form.querySelector("button[type=submit]");
  var section = document.getElementById("results");
  var title = document.getElementById("results-title");
  var badge = document.getElementById("mode-badge");
  var filters = document.getElementById("results-filters");
  var note = document.getElementById("results-note");
  var grid = document.getElementById("results-grid");
  var aiOn = form.getAttribute("data-ai") === "1";
  var requestId = 0;

  function esc(s) {
    return String(s).replace(/[&<>"']/g, function (c) {
      return { "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;", "'": "&#39;" }[c];
    });
  }

  function card(p) {
    var hue = (p.category_id * 47) % 360;
    return (
      '<a class="card" href="' + esc(p.url) + '">' +
      '<div class="tile" style="--hue:' + hue + '"><span>' + esc(p.emoji) + "</span></div>" +
      '<div class="card-body">' +
      '<p class="cat">' + esc(p.category_name) + "</p>" +
      "<h3>" + esc(p.name) + "</h3>" +
      '<p class="brand">' + esc(p.brand) + "</p>" +
      '<p class="row"><strong>' + esc(p.price_text) + '</strong><span class="rating">★ ' + esc(p.rating) + "</span></p>" +
      "</div></a>"
    );
  }

  function show(titleText, opts) {
    section.hidden = false;
    title.textContent = titleText;
    filters.textContent = opts.filters || "";
    note.hidden = !opts.note;
    note.textContent = opts.note || "";
    badge.hidden = !opts.badge;
    badge.textContent = opts.badge || "";
    grid.innerHTML = opts.html || "";
    section.scrollIntoView({ behavior: "smooth", block: "start" });
  }

  async function search(q) {
    q = q.trim();
    if (!q) return;
    var id = ++requestId;
    button.disabled = true;
    button.textContent = "Searching…";
    show("Searching…", { note: aiOn ? "Asking the AI to understand your request. The first search can take a few seconds." : "" });

    try {
      var res = await fetch("api/search.php?q=" + encodeURIComponent(q), { headers: { Accept: "application/json" } });
      var data = await res.json().catch(function () { return {}; });
      if (id !== requestId) return; // a newer search replaced this one
      if (!res.ok || !data.ok) throw new Error(data.error || "Search failed. Please try again.");

      var notes = [];
      if (data.note) notes.push(data.note);
      if (data.ai_notice) notes.push(data.ai_notice);
      var heading = data.count + (data.count === 1 ? " result" : " results") + ' for "' + q + '"';
      show(heading, {
        badge: data.mode === "ai" ? "AI search" : "Keyword search",
        filters: (data.summary || []).join("  ·  "),
        note: notes.join(" "),
        html: data.count ? data.products.map(card).join("") : "",
      });
    } catch (err) {
      if (id !== requestId) return;
      show("Search problem", { note: err.message || "Network error. Check your connection." });
    } finally {
      if (id === requestId) {
        button.disabled = false;
        button.textContent = "Search";
      }
    }
  }

  form.addEventListener("submit", function (e) {
    e.preventDefault();
    var url = new URL(window.location.href);
    url.searchParams.set("q", input.value.trim());
    window.history.replaceState(null, "", url.toString());
    search(input.value);
  });

  document.getElementById("examples").addEventListener("click", function (e) {
    var chip = e.target.closest("[data-q]");
    if (!chip) return;
    input.value = chip.getAttribute("data-q");
    search(input.value);
  });

  var initial = new URLSearchParams(window.location.search).get("q");
  if (initial) {
    input.value = initial;
    search(initial);
  }
})();
