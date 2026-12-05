(() => {
    "use strict";
    const app = document.querySelector(".tw-app");
    if (!app) return;
    const form = app.querySelector(".tw-settings-form");
    const panels = [...app.querySelectorAll("[data-panel]")];
    const storageKey = "tenoweb-panel-" + app.dataset.product;
    function openPanel(id, focus = false) {
        const target = panels.find((panel) => panel.dataset.panel === id);
        if (!target) return;
        panels.forEach((panel) => {
            panel.hidden = panel !== target;
        });
        app.querySelectorAll(".tw-rail [data-panel-link]").forEach((link) => {
            const active = link.dataset.panelLink === id;
            link.classList.toggle("is-current", active);
            if (active) link.setAttribute("aria-current", "location");
            else link.removeAttribute("aria-current");
        });
        try {
            sessionStorage.setItem(storageKey, id);
        } catch (_) {
            /* Storage is optional. */
        }
        history.replaceState(null, "", "#" + id);
        if (focus) {
            const heading = target.querySelector("h2");
            heading.tabIndex = -1;
            heading.focus({ preventScroll: true });
        }
    }
    window.tenowebAdmin = { openPanel };
    if (panels.length) {
        let saved = "";
        try {
            saved = sessionStorage.getItem(storageKey);
        } catch (_) {}
        const requested = location.hash.slice(1);
        openPanel(
            panels.some((p) => p.dataset.panel === requested)
                ? requested
                : panels.some((p) => p.dataset.panel === saved)
                  ? saved
                  : app.dataset.defaultPanel,
        );
        app.querySelectorAll("[data-panel-link]").forEach((link) =>
            link.addEventListener("click", (event) => {
                event.preventDefault();
                openPanel(link.dataset.panelLink, true);
            }),
        );
        window.addEventListener("hashchange", () =>
            openPanel(location.hash.slice(1)),
        );
    }
    const dialog = app.querySelector(".tw-dialog");
    let confirming = false;
    function confirmChange(message) {
        if (confirming) return Promise.resolve(false);
        confirming = true;
        dialog.querySelector("[data-dialog-message]").textContent = message;
        dialog.returnValue = "cancel";
        return new Promise((resolve) => {
            dialog.addEventListener(
                "close",
                () => {
                    confirming = false;
                    resolve(dialog.returnValue === "confirm");
                },
                { once: true },
            );
            dialog.showModal();
        });
    }
    app.addEventListener(
        "submit",
        async (event) => {
            const submitted = event.target;
            if (submitted.closest(".tw-dialog")) return;
            if (submitted.dataset.confirmed === "yes") {
                delete submitted.dataset.confirmed;
                return;
            }
            const clearing = submitted.querySelector(
                '[name$="[clear_api_key]"]:checked',
            );
            const logging = submitted.querySelector('[name$="[logging]"]');
            const deletesLogs =
                logging && logging.defaultChecked && !logging.checked;
            const warning =
                submitted.dataset.confirm ||
                (clearing
                    ? "کلید پیامکی ذخیره‌شده حذف می‌شود. ارسال پیامک افزونه‌های Tenoweb وابسته به این کلید متوقف خواهد شد. ادامه می‌دهید؟"
                    : deletesLogs
                      ? "با غیرفعال کردن ثبت گزارش، رویدادهای ذخیره‌شده این افزونه پاک می‌شوند. ادامه می‌دهید؟"
                      : "");
            if (!warning) return;
            event.preventDefault();
            event.stopImmediatePropagation();
            const submitter = event.submitter;
            if (await confirmChange(warning)) {
                submitted.dataset.confirmed = "yes";
                submitted.requestSubmit(submitter);
            }
        },
        true,
    );
    if (form) {
        function track(event) {
            if (
                !event.target.matches(
                    "input[name],textarea[name],select[name],[data-field],.tenoweb-os-name,.tenoweb-os-source,.tenoweb-os-value",
                )
            )
                return;
            form.classList.add("is-dirty");
        }
        form.addEventListener("input", track);
        form.addEventListener("change", track);
        form.querySelector("[data-discard]").addEventListener(
            "click",
            async () => {
                if (
                    await confirmChange("تغییرات ذخیره‌نشده کنار گذاشته شوند؟")
                ) {
                    window.dispatchEvent(new Event("tenoweb:discard"));
                    location.reload();
                }
            },
        );
        const check = form.querySelector("[data-check-connection]");
        check?.addEventListener("click", async () => {
            const output = form.querySelector("[data-connection-result]");
            output.classList.remove("is-error");
            if (
                form.querySelector("[data-api-input]").value ||
                form.querySelector('[name$="[clear_api_key]"]').checked
            ) {
                output.textContent =
                    "ابتدا تغییر کلید را ذخیره کنید، سپس اتصال را بررسی کنید.";
                return;
            }
            check.disabled = true;
            check.setAttribute("aria-busy", "true");
            output.textContent = "در حال بررسی اتصال…";
            const controller = new AbortController();
            const timer = setTimeout(() => controller.abort(), 20000);
            try {
                const response = await fetch(tenowebAdminUI.url, {
                    method: "POST",
                    credentials: "same-origin",
                    signal: controller.signal,
                    body: new URLSearchParams({
                        action: tenowebAdminUI.action,
                        nonce: tenowebAdminUI.nonce,
                    }),
                });
                const result = await response.json();
                if (!result.success)
                    throw new Error(
                        result.data?.message ||
                            "بررسی اتصال ناموفق بود. صفحه را تازه‌سازی و دوباره تلاش کنید.",
                    );
                output.textContent =
                    result.data.message +
                    " اعتبار پنل: " +
                    result.data.credit +
                    " · " +
                    result.data.checked_at;
            } catch (error) {
                output.classList.add("is-error");
                output.textContent =
                    error.name === "AbortError"
                        ? "زمان بررسی تمام شد. دوباره تلاش کنید."
                        : error instanceof SyntaxError ||
                            error instanceof TypeError
                          ? "پاسخ سرور دریافت نشد. صفحه را تازه‌سازی و دوباره تلاش کنید."
                          : error.message;
            } finally {
                clearTimeout(timer);
                check.disabled = false;
                check.removeAttribute("aria-busy");
            }
        });
        app.querySelectorAll("[data-security-profile]").forEach((button) =>
            button.addEventListener("click", () => {
                const strict = button.dataset.securityProfile === "strict";
                Object.entries({
                    window: 3600,
                    phone_limit: strict ? 3 : 5,
                    ip_limit: strict ? 10 : 20,
                    attempts: strict ? 3 : 5,
                }).forEach(([key, value]) => {
                    const input = document.getElementById("tenoweb-" + key);
                    input.value = value;
                    input.dispatchEvent(new Event("input", { bubbles: true }));
                });
            }),
        );
        const digits = document.getElementById("tenoweb-digits");
        digits?.addEventListener("change", () => {
            const preview = app.querySelector("[data-code-preview]");
            preview.replaceChildren(
                ...Array.from({ length: Number(digits.value) }, () => {
                    const cell = document.createElement("span");
                    cell.textContent = "•";
                    return cell;
                }),
            );
        });
        const resend = document.getElementById("tenoweb-resend");
        resend?.addEventListener("input", () => {
            app.querySelector("[data-resend-preview]").textContent =
                resend.value;
        });
        app.querySelector("[data-expand-rules]")?.addEventListener(
            "click",
            (event) => {
                const items = [
                    ...app.querySelectorAll(".tenoweb-os-status:not([hidden])"),
                ];
                const expand = items.some((item) => !item.open);
                items.forEach((item) => {
                    item.open = expand;
                });
                event.currentTarget.textContent = expand
                    ? "بستن همه"
                    : "باز کردن همه";
            },
        );
    }
    app.querySelector("[data-reset-log-filters]")?.addEventListener(
        "click",
        () => {
            app.querySelectorAll(
                ".tw-log-filters input,.tw-log-filters select",
            ).forEach((input) => {
                input.value = "";
                input.dispatchEvent(
                    new Event(
                        input.tagName === "SELECT" || input.type === "date"
                            ? "change"
                            : "input",
                        { bubbles: true },
                    ),
                );
            });
        },
    );
    app.querySelector("[data-export-table]")?.addEventListener(
        "click",
        (event) => {
            const table = document.getElementById(
                event.currentTarget.dataset.exportTable,
            );
            const cell = (value) =>
                '"' +
                (/^[\s]*[=+\-@\t\r]/.test(value) ? "'" + value : value).replace(
                    /"/g,
                    '""',
                ) +
                '"';
            const csv = [...table.rows]
                .map((row) =>
                    [...row.cells]
                        .map((td) => cell(td.textContent.trim()))
                        .join(","),
                )
                .join("\r\n");
            const url = URL.createObjectURL(
                new Blob(["\uFEFF" + csv], { type: "text/csv;charset=utf-8" }),
            );
            const link = document.createElement("a");
            link.href = url;
            link.download = "tenoweb-" + app.dataset.product + "-logs.csv";
            document.body.append(link);
            link.click();
            link.remove();
            setTimeout(() => URL.revokeObjectURL(url), 1000);
        },
    );
})();
