(() => {
  const root = document.querySelector("#os-outline");
  if (!root) return;
  const $ = (q) => root.querySelector(q),
    ar = root.closest("[dir]").dir === "rtl",
    T = (en, arabic) => (ar ? arabic : en);
  const pageNumber = (s) =>
    page(s) !== s
      ? Number(
          (s.match(/[0-9٠-٩]+\s*$/)?.[0] || "").replace(
            /[٠-٩]/g,
            (d) => d.charCodeAt(0) - 1632,
          ),
        )
      : 0;
  const OR =
    "(?:ال)?(?:أولى|اولى|أول|اول|ثانية|ثاني|ثالثة|ثالث|رابعة|رابع|خامسة|خامس|سادسة|سادس|سابعة|سابع|ثامنة|ثامن|تاسعة|تاسع|عاشرة|عاشر|حادية|حادي)(?:\\s+عشرة?)?";
  const kw = (ar, en) =>
    new RegExp(
      `^(?:(?:ال)?${ar}(?:\\s*(?:[0-9٠-٩]+|${OR})(?=[\\s:.)\\-–—]|$)|\\s*:)|${en}\\s*\\d+)[\\s:.)\\-–—]*(.*)$`,
      "i",
    );
  const RU = kw("وحدة", "unit"),
    RL = kw("درس", "lesson"),
    MULTI = /^\s*[0-9٠-٩]+[.\-][0-9٠-٩]+/;
  const page = (s) =>
    s
      .replace(/(?:\s*(?:\.{2,}|…+|_{2,})\s*|\t\s*|\s{3,})[0-9٠-٩]+\s*$/, "")
      .replace(/[\s.…_]+$/, "");
  const clean = (s) =>
    s
      .trim()
      .replace(/^[•▪●○◦*\-–—]+\s*/, "")
      .replace(
        /^[0-9٠-٩]+(?:[.\-][0-9٠-٩]+)+[.)\-:]?\s*|^[0-9٠-٩]+\s*[.)\-–:]\s*/,
        "",
      )
      .trim();
  function one(s) {
    s = clean(s);
    let m = RU.exec(s);
    if (m) return { k: "u", t: m[1].trim(), x: 1 };
    m = RL.exec(s);
    return m ? { k: "l", t: m[1].trim(), x: 1 } : { t: s };
  }
  function parse(text) {
    const raw = text
        .replace(/\r/g, "")
        .replace(/[\u200e\u200f\u202a-\u202e]/g, "")
        .split("\n"),
      ln = raw.filter((s) => s.trim());
    if (!ln.length) return { r: [], sure: false };
    const cols = ln.filter((s) => (s.split("\t")[1] || "").trim());
    if (cols.length && cols.length * 2 >= ln.length) {
      let last = null;
      const r = [];
      for (const s of ln) {
        const [a, b = ""] = page(s).split("\t");
        if (/^(ال)?وحدة$/.test(a.trim()) && /^(ال)?درس/.test(b.trim()))
          continue;
        const t = one(a).t;
        if (a.trim() && t !== last) r.push({ k: "u", t: (last = t) });
        if (b.trim()) r.push({ k: "l", t: one(b).t, from: pageNumber(s) });
      }
      return { r, sure: true };
    }
    let r = ln.map((s) => ({
      ...one(page(s)),
      from: pageNumber(s),
      ind: /^\s/.test(s),
      multi: MULTI.test(s),
    }));
    r = r.filter((x, i) => {
      if (x.x && !x.t && r[i + 1] && !r[i + 1].x) {
        r[i + 1].k = x.k;
        r[i + 1].x = 1;
        return false;
      }
      return true;
    });
    let sure = true;
    if (r.some((x) => x.k === "u")) r.forEach((x) => (x.k ??= "l"));
    else if (r.some((x) => x.multi) && r.some((x) => !x.multi))
      r.forEach((x) => {
        x.k = x.multi ? "l" : "u";
        x.t = x.t.replace(/^[0-9٠-٩]+\s+/, "");
      });
    else if (r.some((x) => x.ind) && !r[0].ind)
      r.forEach((x) => (x.k = x.ind ? "l" : "u"));
    else {
      const bl = raw
        .join("\n")
        .trim()
        .split(/\n\s*\n/)
        .map((b) => b.split("\n").filter((s) => s.trim()).length);
      if (
        bl.length > 1 &&
        bl.every((n) => n > 1) &&
        bl.reduce((a, b) => a + b) === r.length
      ) {
        let i = 0;
        for (const n of bl)
          for (let j = 0; j < n; j++) r[i++].k = j ? "l" : "u";
      } else {
        sure = false;
        r.forEach((x, i) => (x.k = i ? "l" : "u"));
      }
    }
    return { r: r.map(({ k, t, from }) => ({ k, t, from })), sure };
  }
  const term = $("[name=term]"),
    pair = $("[name=pair]"),
    editor = $("#os-editor"),
    dialog = $("dialog"),
    msg = $("#os-message");
  const esc = (s) =>
    String(s ?? "").replace(/[&<>"']/g, (c) => "&#" + c.charCodeAt(0) + ";");
  const btn = (action, text, title = text) =>
    `<button type="button" data-act="${action}" title="${esc(title)}" aria-label="${esc(title)}">${text}</button>`;
  const lesson = (title = "", details = {}) => ({ title, ...details });
  const unit = (u = { name: "", lessons: [""] }) => ({
    name: u.name,
    note: u.note || "",
    lessons: u.lessons.map((t, i) => lesson(t, u.details?.[i])),
  });
  let units = [],
    history = [],
    scope = {},
    complete = false,
    records = [],
    previous = [],
    version = "",
    timer,
    dirty = false,
    busy = false,
    saving,
    drag;
  const active = (u) => u.name.trim() || u.lessons.some((l) => l.title.trim());
  const payload = (send) =>
    units
      .filter((u) => !send || active(u))
      .map((u) => {
        const ls = u.lessons.filter((l) => !send || l.title.trim());
        return {
          name: u.name,
          note: u.note,
          lessons: ls.map((l) => l.title),
          details: ls.map(({ from, to, periods }) => ({ from, to, periods })),
        };
      });
  async function request(op, extra = {}) {
    const res = await fetch(root.dataset.url, {
      method: "POST",
      body: new URLSearchParams({
        action: "olama_outline",
        nonce: root.dataset.nonce,
        ...scope,
        version,
        op,
        ...extra,
      }),
    });
    if (res.status === 409)
      throw Error(
        T(
          "Changed elsewhere. Copy your edits before refreshing.",
          "تغيّرت البيانات في نافذة أخرى. انسخ تعديلاتك قبل التحديث.",
        ),
      );
    const json = await res.json();
    if (!json.success)
      throw Error(
        T("Check your assignment and entries.", "تحقق من التكليف والبيانات."),
      );
    version = json.data.version;
    return json.data;
  }
  function fail(e) {
    msg.textContent = T("Operation failed. ", "تعذرت العملية. ") + e.message;
    msg.className = "os-error";
  }
  async function flush() {
    clearTimeout(timer);
    if (saving) await saving;
    if (!dirty) return;
    dirty = false;
    saving = request("save", { units: JSON.stringify(payload(false)) });
    try {
      await saving;
      if (!dirty) msg.textContent = T("✓ Draft saved", "✓ تم حفظ المسودة");
      msg.className = "";
    } catch (e) {
      dirty = true;
      throw e;
    } finally {
      saving = null;
    }
  }
  function changed() {
    complete = false;
    dirty = true;
    msg.textContent = T("Saving…", "جارٍ الحفظ…");
    clearTimeout(timer);
    timer = setTimeout(() => flush().catch(fail), 600);
    summary();
  }
  window.addEventListener("beforeunload", (e) => {
    if (dirty || saving) {
      e.preventDefault();
      e.returnValue = "";
    }
  });
  async function switchTo(op = "load", record = "") {
    if (busy) return;
    busy = true;
    editor.inert = term.disabled = pair.disabled = true;
    const old = scope;
    try {
      await flush();
      scope = { term: term.value, pair: pair.value };
      if (!scope.term || !scope.pair) {
        editor.hidden = true;
        msg.textContent = "";
        return;
      }
      msg.textContent = T("Loading…", "جارٍ التحميل…");
      if (op === "send") {
        await request("send", {
          units: JSON.stringify(payload(true)),
          finish: $("#os-confirm-all")?.checked ? "1" : "0",
        });
        op = "load";
        editor.hidden = true;
      }
      const data = await request(op, { record });
      complete = data.complete;
      records = data.records;
      previous = data.previous;
      units = data.draft.map(unit);
      history = [];
      if (!units.length && !records.length) units.push(unit());
      editor.hidden = false;
      render();
      msg.className = "";
      msg.textContent = T(
        "Enter adds a lesson. Press Enter on an empty lesson to start a unit.",
        "Enter لإضافة درس، واضغطه على درس فارغ لبدء وحدة.",
      );
    } catch (e) {
      scope = old;
      term.value = scope.term || "";
      pair.value = scope.pair || "";
      fail(e);
    } finally {
      editor.inert = term.disabled = pair.disabled = busy = false;
    }
  }
  term.onchange = pair.onchange = () => switchTo();
  const blank = T("Unit title", "عنوان الوحدة"),
    lt = T("Lesson title", "عنوان الدرس");
  const actions = () =>
    `<span class="os-actions">${btn("up", "↑", T("Move up", "نقل لأعلى"))}${btn("down", "↓", T("Move down", "نقل لأسفل"))}${btn("delete", "×", T("Remove", "حذف"))}</span>`;
  function numbers(l) {
    return ["from", "to", "periods"]
      .map(
        (k, i) =>
          `<label>${[T("First page", "من صفحة"), T("Last page", "إلى صفحة"), T("Periods", "الحصص")][i]} <input type="number" min="1" data-key="${k}" value="${esc(l[k] || (i === 2 ? 1 : ""))}"></label>`,
      )
      .join("");
  }
  const grip = '<span draggable="true" class="os-grip">⠿</span>';
  const metadata = (d) =>
    [
      d?.from || d?.to
        ? T("pp. ", "ص ") + (d.from || "…") + "–" + (d.to || "…")
        : "",
      d?.periods ? T("Periods ", "حصص ") + d.periods : "",
    ]
      .filter(Boolean)
      .join(" · ");
  function list(u) {
    return `<strong>${esc(u.name)}</strong><ol>${u.lessons.map((t, i) => `<li>${esc(t)} <small>${esc(metadata(u.details?.[i]))}</small></li>`).join("")}</ol>`;
  }
  function render() {
    editor.innerHTML = `<div class="os-bar">${btn("new", T("+ Unit", "+ وحدة جديدة"))}${btn("paste", T("Paste contents", "لصق الفهرس"))}${btn("copy", T("Copy previous year", "نسخ من العام السابق"))}${btn("fold", T("Collapse / expand all", "طي / توسيع الكل"))}${btn("undo", T("Undo", "تراجع"))}</div>
 ${records
   .map(
     (
       r,
     ) => `<details class="os-record"><summary><span class="oc-status ${esc(r.status)}">${{ pending: T("Pending", "بانتظار الاعتماد"), approved: T("Approved", "معتمد"), returned: T("Returned", "معاد للتعديل") }[r.status]}</span> ${r.units.map((u) => esc(u.name)).join(" · ")}</summary>
 ${r.units.map((u) => list(u) + (u.note ? "<p>" + esc(u.note) + "</p>" : "")).join("")}
 ${r.status === "approved" ? "" : btn("edit", r.status === "pending" ? T("Withdraw submission to edit", "سحب الطلب للتعديل") : T("Revise", "تعديل")).replace("<button", '<button data-record="' + Number(r.id) + '"')}</details>`,
   )
   .join("")}
 ${units
   .map(
     (u, i) => `<div class="os-card" data-u="${i}">
 <div class="os-row os-head">${grip}<b>${i + 1}</b><input type="text" maxlength="255" data-key="name" value="${esc(u.name)}" placeholder="${blank}" aria-label="${blank} ${i + 1}"><small>${T("Draft", "مسودة")}</small>${actions()}${btn("toggle", u.closed ? "▸" : "▾", T("Toggle lessons", "طي أو عرض الدروس"))}</div>
 ${u.note ? "<p>" + esc(u.note) + "</p>" : ""}
 ${u.closed ? "" : u.lessons.map((l, j) => `<div data-l="${j}"><div class="os-row">${grip}<small>${j + 1}</small><input type="text" data-key="title" value="${esc(l.title)}" placeholder="${lt}" aria-label="${lt} ${j + 1}">${btn("info", l.from || l.to || l.periods ? "•••" : "…", T("Pages and periods", "الصفحات والحصص"))}${actions()}</div>${l.show ? '<div class="os-row os-numbers">' + numbers(l) + "</div>" : ""}</div>`).join("") + btn("lesson", T("+ Lesson", "+ درس"))}</div>`,
   )
   .join("")}
 <div id="os-finish"></div><div class="os-bar os-bottom">${btn("new", T("+ Unit", "+ وحدة"))}<span id="os-count"></span>${btn("retry", T("Save draft", "حفظ المسودة"))}${btn("review", T("Review and submit", "مراجعة وإرسال للاعتماد"))}</div>`;
    summary();
  }
  function summary() {
    const data = payload(true);
    $("#os-finish").innerHTML =
      !data.length &&
      records.length &&
      !records.some((r) => r.status === "returned")
        ? complete
          ? "✓ " +
            T("All units entered", "تم تأكيد اكتمال المنهج") +
            " " +
            btn("reopen", T("Reopen", "إلغاء التأكيد"))
          : btn(
              "complete",
              T(
                "Confirm all units for this semester have been entered",
                "تأكيد اكتمال إدخال جميع وحدات المنهج لهذا الفصل",
              ),
            )
        : "";
    $("#os-count").textContent =
      T("Units ", "الوحدات ") +
      data.length +
      " · " +
      T("Lessons ", "الدروس ") +
      data.reduce((n, u) => n + u.lessons.length, 0);
    $("[data-act=review]").disabled = !data.length;
    $("[data-act=undo]").disabled = !history.length;
  }
  function mark() {
    history.push(structuredClone(units));
    if (history.length > 40) history.shift();
  }
  function at(el) {
    const i = Number(el.closest("[data-u]")?.dataset.u),
      j = Number(el.closest("[data-l]")?.dataset.l),
      u = units[i];
    return { i, j, u, l: u?.lessons[j] };
  }
  function done(i, j) {
    render();
    changed();
    if (i != null)
      $(
        `[data-u="${i}"] ${j == null ? "[data-key=name]" : '[data-l="' + j + '"] [data-key=title]'}`,
      )?.focus();
  }
  editor.oninput = (e) => {
    const el = e.target,
      { u, l } = at(el);
    if (!el.dataset.key) return;
    if (!el.dataset.modified) {
      mark();
      el.dataset.modified = "1";
    }
    (l || u)[el.dataset.key] = el.value;
    changed();
  };
  editor.onfocusout = (e) => delete e.target.dataset.modified;
  editor.onkeydown = (e) => {
    if (e.isComposing || e.target.type !== "text") return;
    const { u, l, i, j } = at(e.target);
    if (e.key === "Enter") {
      e.preventDefault();
      mark();
      u.closed = false;
      if (!l) {
        if (!u.lessons.length) u.lessons.push(lesson());
        done(i, 0);
      } else if (!l.title.trim()) {
        const next = unit();
        next.lessons.push(...u.lessons.splice(j + 1));
        u.lessons.splice(j, 1);
        units.splice(i + 1, 0, next);
        done(i + 1);
      } else {
        u.lessons.splice(j + 1, 0, lesson());
        done(i, j + 1);
      }
    } else if (e.key === "Backspace" && l && !l.title) {
      e.preventDefault();
      mark();
      u.lessons.splice(j, 1);
      done(i, j ? j - 1 : null);
    }
  };
  editor.onpaste = (e) => {
    const text = e.clipboardData.getData("text/plain");
    if (!text.trim().includes("\n") || e.target.type !== "text") return;
    e.preventDefault();
    const { u, l, i, j } = at(e.target),
      parsed = parse(text);
    if (!l || parsed.sure) return paste(text);
    mark();
    const lines = parsed.r.map((x) => lesson(x.t, { from: x.from }));
    const pos = l.title.trim() ? j + 1 : j;
    u.lessons.splice(pos, l.title.trim() ? 0 : 1, ...lines);
    done(i, pos + lines.length - 1);
  };
  function modal(title, body, action, apply) {
    dialog.innerHTML = `<h2>${title}</h2>${body}<div class="os-bar">${btn("cancel", T("Cancel", "إلغاء"))}${btn("apply", action)}</div>`;
    dialog.querySelector("[data-act=cancel]").onclick = () => dialog.close();
    dialog.querySelector("[data-act=apply]").onclick = () => {
      if (apply() !== false) dialog.close();
    };
    dialog.showModal();
  }
  function append(data) {
    if (!data.length) return false;
    mark();
    units = units.filter(active);
    let i = units.length;
    units.push(...data);
    done(i);
  }
  function paste(text = "") {
    let rows = [];
    modal(
      T("Paste contents", "لصق الفهرس"),
      `<textarea rows="6" placeholder="${T("Unit 1: …", "الوحدة الأولى: …")}"></textarea><p>${T("Tap a row to switch between unit and lesson.", "اضغط على السطر لتبديله بين وحدة ودرس.")}</p><div id="os-lines"></div>`,
      T("Add", "إضافة"),
      () => {
        const data = [];
        for (const x of rows) {
          if (x.k === "u") data.push({ name: x.t, lessons: [] });
          else {
            if (!data.length) data.push({ name: "", lessons: [] });
            data.at(-1).lessons.push(lesson(x.t, { from: x.from }));
          }
        }
        return append(data);
      },
    );
    const raw = $("dialog textarea"),
      lines = $("#os-lines");
    function preview() {
      lines.innerHTML = rows
        .map((x, i) =>
          btn(
            i,
            (x.k === "u" ? T("Unit", "وحدة") : T("Lesson", "درس")) +
              " · " +
              esc(x.t) +
              (x.from ? " · " + x.from : ""),
          ),
        )
        .join("");
      $("[data-act=apply]").disabled = !rows.length;
    }
    lines.onclick = (e) => {
      const x = rows[e.target.dataset.act];
      if (x) {
        x.k = x.k === "u" ? "l" : "u";
        preview();
      }
    };
    raw.oninput = () => {
      rows = parse(raw.value).r;
      preview();
    };
    raw.value = text;
    raw.oninput();
    raw.focus();
  }
  function review() {
    const names = new Set(
      records.flatMap((r) => r.units.map((u) => u.name.trim().toLowerCase())),
    );
    for (const u of units.filter(active)) {
      const name = u.name.trim().toLowerCase();
      if (
        !name ||
        names.has(name) ||
        name.length > 255 ||
        !u.lessons.some((l) => l.title.trim()) ||
        u.lessons.some(
          (l) =>
            [l.from, l.to, l.periods].some(
              (x) =>
                x !== undefined &&
                x !== "" &&
                x !== 0 &&
                (!Number.isInteger(+x) || +x < 1),
            ) ||
            +l.periods > 127 ||
            (+l.to && +l.to < +l.from) ||
            (!l.title.trim() && (l.from || l.to || +l.periods > 1)),
        )
      ) {
        u.closed = false;
        render();
        $(`[data-u="${units.indexOf(u)}"] input`).focus();
        alert(
          T(
            "Check unit title, duplicate names, lessons, page range and periods (1–127).",
            "تحقق من عنوان الوحدة وعدم تكراره والدروس ونطاق الصفحات وعدد الحصص (١–١٢٧).",
          ),
        );
        return;
      }
      names.add(name);
    }
    modal(
      T("Submit for approval", "إرسال للاعتماد"),
      "<p>" +
        esc(
          pair.selectedOptions[0].text + " · " + term.selectedOptions[0].text,
        ) +
        "</p>" +
        payload(true).map(list).join("") +
        (records.some((r) => r.status === "returned")
          ? ""
          : `<label><input type="checkbox" id="os-confirm-all"> ${T("These are the last units for this semester", "أؤكد اكتمال إدخال جميع وحدات المنهج لهذا الفصل")}</label>`),
      T("Submit", "إرسال"),
      () => {
        switchTo("send");
      },
    );
  }
  function move(a, b) {
    if (!a.u || !b.u) return;
    if (a.l) {
      mark();
      a.u.lessons.splice(a.j, 1);
      b.u.closed = false;
      const j = Number.isNaN(b.j) ? 0 : b.j;
      b.u.lessons.splice(j, 0, a.l);
      done(b.i, j);
    } else if (a.i !== b.i) {
      mark();
      units.splice(a.i, 1);
      units.splice(b.i, 0, a.u);
      done(b.i);
    }
  }
  editor.ondragstart = (e) => {
    if (e.target.matches(".os-grip")) {
      drag = at(e.target);
      e.dataTransfer.setData("text/plain", "");
    }
  };
  editor.ondragover = (e) => {
    if (drag) e.preventDefault();
  };
  editor.ondrop = (e) => {
    if (drag) {
      e.preventDefault();
      move(drag, at(e.target));
      drag = null;
    }
  };
  editor.ondragend = () => (drag = null);
  editor.onclick = (e) => {
    const b = e.target.closest("[data-act]");
    if (!b) return;
    const a = b.dataset.act,
      { i, j, u, l } = at(b);
    switch (a) {
      case "complete":
      case "reopen":
        if (
          a === "reopen" ||
          confirm(
            T(
              "Have you submitted all units for this semester?",
              "هل أرسلت جميع وحدات المنهج لهذا الفصل؟",
            ),
          )
        )
          switchTo(a);
        return;
      case "paste":
        return paste();
      case "review":
        return review();
      case "copy":
        if (!previous.length)
          return alert(
            T(
              "No published units for the corresponding semester last year.",
              "لا توجد وحدات منشورة للفصل المقابل من العام السابق.",
            ),
          );
        return modal(
          T("Select units", "اختر الوحدات"),
          previous
            .map(
              (u) =>
                '<label><input type="checkbox" checked>' + list(u) + "</label>",
            )
            .join(""),
          T("Copy", "نسخ"),
          () =>
            append(
              previous
                .filter((_, i) => dialog.querySelectorAll("input")[i].checked)
                .map(unit),
            ),
        );
      case "edit":
        if (
          confirm(
            T("Move this submission to drafts?", "نقل هذا الطلب إلى المسودة؟"),
          )
        )
          switchTo("edit", b.dataset.record);
        return;
      case "retry":
        if (complete && !dirty) return;
        dirty = true;
        return flush().catch(fail);
      case "undo":
        if (history.length) {
          units = history.pop();
          done();
        }
        return;
      case "fold": {
        const closed = units.some((x) => !x.closed);
        units.forEach((x) => (x.closed = closed));
        return render();
      }
      case "toggle":
        u.closed = !u.closed;
        return render();
      case "info":
        l.show = !l.show;
        return render();
      case "new":
        mark();
        units.push(unit());
        return done(units.length - 1);
      case "lesson":
        mark();
        u.lessons.push(lesson());
        return done(i, u.lessons.length - 1);
      case "delete":
        mark();
        if (l) u.lessons.splice(j, 1);
        else units.splice(i, 1);
        return done();
      case "up":
      case "down": {
        const d = a === "up" ? -1 : 1;
        if (l && u.lessons[j + d]) return move(at(b), { u, i, j: j + d });
        const target = units[i + d];
        if (target)
          return move(at(b), {
            u: target,
            i: i + d,
            j: d < 0 ? target.lessons.length : 0,
          });
      }
    }
  };
  if (term.value && pair.value) switchTo();
})();
