(() => {
  const root = document.querySelector("#os-review");
  if (!root) return;
  const $ = (q) => root.querySelector(q),
    ar = root.closest("[dir]").dir === "rtl",
    t = (en, a) => (ar ? a : en);
  const esc = (s) =>
    String(s ?? "").replace(/[&<>"']/g, (c) => "&#" + c.charCodeAt(0) + ";");
  const states = {
    all: t("All subjects", "إجمالي المواد"),
    approved: t("Fully approved", "معتمدة بالكامل"),
    pending: t("Awaiting review", "بانتظار الاعتماد"),
    draft: t("In progress", "قيد الإدخال"),
    missing: t("Not entered", "لم تُدخل"),
    returned: t("Returned", "معادة للتعديل"),
  };
  const labels = {
    grade: t("Grade", "الصف"),
    subject: t("Subject", "المادة"),
    teacher: t("Teacher", "المعلم"),
    status: t("Status", "الحالة"),
  };
  const none = t("Unassigned", "غير مسند"),
    unfinished = t("Incomplete", "غير المنجزة"),
    units = t("Units", "الوحدات"),
    lessons = t("Lessons", "الدروس"),
    last = t("Last activity", "آخر نشاط"),
    progress = t("Approval", "نسبة الاعتماد");
  const term = $("#sr-term"),
    body = $("#sr-body"),
    dialog = $("dialog"),
    msg = $("[role=status]");
  let cells = [],
    visible = [],
    selected,
    busy = false;
  const unique = (a) => [...new Set(a)];
  const teachers = (c) => Object.values(c.teachers).join("، ") || none;
  const rate = (a) =>
    a.length
      ? Math.round(
          (100 * a.filter((c) => c.status === "approved").length) / a.length,
        ) + "%"
      : "—";
  function summarize(c) {
    c.gradeId = c.key.split("-")[0];
    c.total = c.lessons = c.approved = c.pending = 0;
    for (const r of c.records) {
      c.total += r.units.length;
      if (["approved", "pending"].includes(r.status))
        c[r.status] += r.units.length;
      for (const u of r.units) c.lessons += u.count ?? u.lessons.length;
    }
    c.confirmedAll =
      c.records.length > 0 &&
      c.records.every((r) => c.confirmed.includes(r.teacher));
    c.status = !c.total
      ? "missing"
      : c.records.some((r) => r.status === "returned")
        ? "returned"
        : c.pending
          ? "pending"
          : c.approved === c.total && c.confirmedAll
            ? "approved"
            : "draft";
    return c;
  }
  function filters() {
    const options = {
      grade: new Map(cells.map((c) => [c.gradeId, c.grade])),
      subject: new Map(cells.map((c) => [c.subject, c.subject])),
      teacher: new Map([
        ["none", none],
        ...cells.flatMap((c) => Object.entries(c.teachers)),
      ]),
      status: new Map([
        ...Object.entries(states).slice(1),
        ["unfinished", unfinished],
        ["queue", t("Needs review", "تحتاج اعتمادًا")],
      ]),
    };
    for (const [key, label] of Object.entries(labels)) {
      let sel = $("#sr-" + key);
      if (!sel) {
        $(".sr-filters").insertAdjacentHTML(
          "beforeend",
          `<label>${label}<select id="sr-${key}"></select></label>`,
        );
        sel = $("#sr-" + key);
        sel.onchange = render;
      }
      const value = sel.value;
      sel.replaceChildren(new Option(t("All", "الكل"), ""));
      for (const [v, text] of options[key]) sel.add(new Option(text, v));
      if (options[key].has(value)) sel.value = value;
    }
  }
  const tag = (c) =>
    `<span class="sr-tag ${c.status}">${states[c.status]}</span>`;
  const heading = (cols) =>
    "<thead><tr>" +
    cols.map((x) => "<th>" + esc(x) + "</th>").join("") +
    "</tr></thead>";
  const cols = [
    labels.grade,
    labels.subject,
    labels.teacher,
    labels.status,
    units,
    lessons,
    states.pending,
    last,
  ];
  const values = (c) => [
    c.grade,
    c.subject,
    teachers(c),
    states[c.status],
    c.total,
    c.lessons,
    c.pending,
    c.last || "—",
  ];
  function render() {
    const grade = $("#sr-grade").value,
      subject = $("#sr-subject").value,
      teacher = $("#sr-teacher").value,
      status = $("#sr-status").value;
    const base = cells.filter(
      (c) =>
        (!grade || grade === c.gradeId) &&
        (!subject || subject === c.subject) &&
        (!teacher ||
          (teacher === "none"
            ? !Object.keys(c.teachers).length
            : Object.hasOwn(c.teachers, teacher))),
    );
    visible = base.filter(
      (c) =>
        !status ||
        (status === "unfinished"
          ? c.status !== "approved"
          : status === "queue"
            ? c.pending
            : c.status === status),
    );
    const subjects = unique(base.map((c) => c.subject)),
      grades = unique(base.map((c) => c.gradeId));
    const matrix = grades
      .map((id) => {
        const row = base.filter((c) => c.gradeId === id);
        return (
          "<tr><th>" +
          esc(row[0].grade) +
          "</th>" +
          subjects
            .map((s) => {
              const c = row.find((x) => x.subject === s);
              if (!c) return "<td>—</td>";
              const info = cols
                .map((label, i) => label + " · " + values(c)[i])
                .join("\n");
              return `<td><button class="sr-cell ${c.status}" data-key="${c.key}" title="${esc(info)}" aria-label="${esc(info)}" ${visible.includes(c) ? "" : "disabled"}><bdi>${c.approved}/${c.total}</bdi><small>${states[c.status]}</small></button></td>`;
            })
            .join("") +
          "<th>" +
          rate(row) +
          "</th></tr>"
        );
      })
      .join("");
    body.innerHTML = `<div class="sr-stats">${Object.entries(states)
      .map(
        ([k, v]) =>
          `<button class="${k}" data-filter="${k}" aria-pressed="${(status || "all") === k}"><b>${k === "all" ? base.length : base.filter((c) => c.status === k).length}</b>${v}</button>`,
      )
      .join("")}</div>
 <div class="sr-line"><h3>${t("Curriculum progress", "خريطة إنجاز المناهج")}</h3><strong>${progress} · ${rate(base)}</strong><progress max="${base.length || 1}" value="${base.filter((c) => c.status === "approved").length}"></progress></div>
 <p>${t("Approved units / entered units. Full approval requires confirmation from each contributor.", "الوحدات المعتمدة / الوحدات المدخلة. يشترط للاعتماد الكامل تأكيد كل معلم مشارك اكتمال الإدخال.")}</p>
 <div class="sr-scroll"><table>${heading([labels.grade, ...subjects, progress])}<tbody>${matrix}</tbody></table></div>
 <div class="sr-line"><h3>${t("Follow-up", "قائمة المتابعة")} (${visible.length})</h3>
 <button data-filter="queue">${t("Needs review", "تحتاج اعتمادًا")} (${base.filter((c) => c.pending).length})</button><button data-filter="unfinished">${unfinished}</button><button data-filter="all">${states.all}</button><button id="sr-export">${t("Export CSV", "تصدير CSV")}</button></div>
 <div class="sr-scroll"><table>${heading(cols)}<tbody>${visible.map((c) => `<tr><td>${esc(c.grade)}</td><td><button data-key="${c.key}">${esc(c.subject)}</button></td><td>${esc(teachers(c))}</td><td>${tag(c)}</td><td>${c.total}</td><td>${c.lessons}</td><td>${c.pending}</td><td><bdi>${esc(c.last || "—")}</bdi></td></tr>`).join("")}</tbody></table></div>${visible.length ? "" : "<p>" + t("No results", "لا توجد نتائج") + "</p>"}`;
    $("#sr-export").onclick = () => {
      const csv = [cols, ...visible.map(values)]
        .map((row) =>
          row
            .map(
              (x) =>
                '"' +
                String(x)
                  .replace(/^([\s]*[=+@-])/, "'$1")
                  .replaceAll('"', '""') +
                '"',
            )
            .join(","),
        )
        .join("\r\n");
      const a = document.createElement("a");
      a.href = URL.createObjectURL(
        new Blob(["\ufeff", csv], { type: "text/csv;charset=utf-8" }),
      );
      a.download = "curriculum-" + term.value + ".csv";
      a.click();
      setTimeout(() => URL.revokeObjectURL(a.href), 1000);
    };
  }
  function openCell(c) {
    selected = c;
    const reviewable = c.records.some((r) => r.canReview);
    dialog.innerHTML = `<div class="sr-line"><h2>${esc(c.grade)} · ${esc(c.subject)}</h2><button id="sr-close">${t("Close", "إغلاق")}</button></div>
 <p>${esc(term.selectedOptions[0].text)} · ${esc(teachers(c))}</p>
 ${tag(c)} · ${units} ${c.total} · ${lessons} ${c.lessons}
 <div class="sr-line"><button id="sr-expand">${t("Expand / collapse", "توسيع / طي الكل")}</button>${reviewable ? '<button id="sr-select">' + t("Select all pending", "تحديد كل المعلق") + "</button>" : ""}</div>
 ${c.records
   .map(
     (
       r,
     ) => `<article>${r.canReview ? `<label><input type="checkbox" value="${r.id}"> ${t("Select", "تحديد")}</label>` : ""}
 <span class="sr-tag ${r.status}">${r.status === "approved" ? t("Approved", "معتمد") : states[r.status]}</span> ${esc(c.teachers[r.teacher])}
 <small>${c.confirmed.includes(r.teacher) ? t("Confirmed", "أكد الاكتمال") : t("Not confirmed", "لم يؤكد الاكتمال")}</small>
 ${r.units
   .map((u) =>
     r.status === "draft"
       ? "<p>" + lessons + " · " + u.count + "</p>"
       : `<details><summary>${esc(u.name)} (${u.lessons.length})</summary><ol>${u.lessons
           .map((l, i) => {
             const d = u.details?.[i] || {};
             return (
               "<li>" +
               esc(l) +
               " <small>" +
               esc(
                 [
                   d.from || d.to
                     ? t("Pages ", "ص ") + (d.from || "…") + "–" + (d.to || "…")
                     : "",
                   d.periods ? t("Periods ", "حصص ") + d.periods : "",
                 ]
                   .filter(Boolean)
                   .join(" · "),
               ) +
               "</small></li>"
             );
           })
           .join("")}</ol>${esc(u.note)}</details>`,
   )
   .join("")}</article>`,
   )
   .join("")}
 ${reviewable ? `<footer><textarea rows="2" placeholder="${t("Reason required for returns", "سبب الإعادة مطلوب عند إعادة الوحدات")}"></textarea><div class="sr-line"><button id="sr-ok">${t("Approve selected", "اعتماد المحدد")}</button><button id="sr-back">${t("Return selected", "إعادة المحدد للتعديل")}</button></div></footer>` : ""}
 <p role="alert"></p>`;
    $("#sr-close").onclick = () => dialog.close();
    $("#sr-expand").onclick = () => {
      const ds = [...dialog.querySelectorAll("details")],
        open = ds.some((d) => !d.open);
      ds.forEach((d) => (d.open = open));
    };
    if (reviewable) {
      const boxes = [...dialog.querySelectorAll("input")];
      $("#sr-select").onclick = () => {
        const checked = boxes.some((b) => !b.checked);
        boxes.forEach((b) => (b.checked = checked));
      };
      function decide(decision) {
        const ids = boxes.filter((b) => b.checked).map((b) => b.value),
          note = $("textarea").value.trim();
        if (!ids.length || (decision === "returned" && !note)) {
          $("[role=alert]").textContent = t(
            "Select submissions and give a reason for returns.",
            "حدد الطلبات واكتب سبب الإعادة عند طلب التعديل.",
          );
          return;
        }
        if (
          confirm(
            (decision === "approved"
              ? t("Approve and publish", "اعتماد ونشر")
              : t("Return", "إعادة")) +
              " · " +
              c.subject +
              " (" +
              ids.length +
              ")؟",
          )
        )
          load({ decision, ids: ids.join(","), pair: c.key, note });
      }
      $("#sr-ok").onclick = () => decide("approved");
      $("#sr-back").onclick = () => decide("returned");
    }
    if (!dialog.open) dialog.showModal();
  }
  body.onclick = (e) => {
    const b = e.target.closest("button");
    if (!b || busy) return;
    if (b.dataset.filter) {
      const sel = $("#sr-status");
      sel.value = b.dataset.filter === "all" ? "" : b.dataset.filter;
      render();
    }
    if (b.dataset.key) openCell(cells.find((c) => c.key === b.dataset.key));
  };
  async function load(extra = {}) {
    if (busy) return;
    busy = term.disabled = dialog.inert = true;
    msg.textContent = t("Updating…", "جارٍ التحديث…");
    if (!extra.decision) {
      cells = [];
      visible = [];
      body.replaceChildren();
    }
    try {
      const response = await fetch(root.dataset.url, {
        method: "POST",
        body: new URLSearchParams({
          action: "olama_review",
          nonce: root.dataset.nonce,
          term: term.value,
          ...extra,
        }),
      });
      const result = await response.json();
      if (!result.success) throw Error();
      cells = result.data.map(summarize);
      filters();
      render();
      msg.textContent = extra.decision
        ? t("Updated", "تم تحديث حالة المنهج")
        : "";
      if (dialog.open) openCell(cells.find((c) => c.key === selected.key));
    } catch {
      msg.textContent = t(
        "Refresh to verify the latest status.",
        "تعذر تحديث البيانات. حدّث الصفحة للتحقق من الحالة.",
      );
      if (dialog.open) $("[role=alert]").textContent = msg.textContent;
    } finally {
      busy = term.disabled = dialog.inert = false;
    }
  }
  term.onchange = () => load();
  load();
})();
