(() => {
    "use strict";
    const form = document.getElementById("tenoweb-os-settings");
    const logTable = document.querySelector(".tenoweb-os-logs");
    if (logTable) {
        const logRows = Array.from(logTable.querySelectorAll("tbody tr")),
            search = document.getElementById("tenoweb-os-log-search"),
            audience = document.getElementById("tenoweb-os-log-audience"),
            previous = document.getElementById("tenoweb-os-log-prev"),
            next = document.getElementById("tenoweb-os-log-next"),
            pagination = document.querySelector(".tenoweb-os-log-pagination"),
            empty = document.querySelector(".tenoweb-os-log-empty");
        const date = document.getElementById("tenoweb-os-log-date"),
            result = document.getElementById("tenoweb-os-log-result");
        [date, result].forEach((input) =>
            input?.addEventListener("change", () => {
                page = 0;
                renderLogs();
            }),
        );
        let page = 0;
        function renderLogs() {
            const query = search.value.trim().toLowerCase(),
                matches = logRows.filter(
                    (row) =>
                        (!audience.value ||
                            row.dataset.audience === audience.value) &&
                        (!date?.value || row.dataset.date === date.value) &&
                        (!result?.value ||
                            row.dataset.result === result.value) &&
                        row.textContent.toLowerCase().includes(query),
                ),
                pages = Math.max(1, Math.ceil(matches.length / 20));
            page = Math.max(0, Math.min(page, pages - 1));
            logRows.forEach((row) => {
                row.hidden = true;
            });
            matches.slice(page * 20, page * 20 + 20).forEach((row) => {
                row.hidden = false;
            });
            document.getElementById("tenoweb-os-log-count").textContent =
                matches.length.toLocaleString("en-US") + " رویداد";
            document.getElementById("tenoweb-os-log-page").textContent =
                "صفحه " +
                (page + 1).toLocaleString("en-US") +
                " از " +
                pages.toLocaleString("en-US");
            pagination.hidden = matches.length <= 20;
            empty.hidden = matches.length > 0;
            empty.textContent = logRows.length
                ? "گزارشی با این جستجو پیدا نشد."
                : "هنوز گزارشی ثبت نشده است.";
            previous.disabled = page === 0;
            next.disabled = page >= pages - 1;
        }
        search.addEventListener("input", () => {
            page = 0;
            renderLogs();
        });
        audience.addEventListener("change", () => {
            page = 0;
            renderLogs();
        });
        previous.addEventListener("click", () => {
            page--;
            renderLogs();
        });
        next.addEventListener("click", () => {
            page++;
            renderLogs();
        });
        renderLogs();
    }
    if (!form) return;
    const rows = (rule) =>
        Array.from(rule.querySelectorAll(".tenoweb-os-rows tr"))
            .map((row) => ({
                name: row
                    .querySelector(".tenoweb-os-name")
                    .value.trim()
                    .replace(/^#|#$/g, ""),
                value: row.querySelector(".tenoweb-os-value").value,
            }))
            .filter((row) => row.name || row.value);
    const message = form.querySelector(".tenoweb-os-save-message");
    let dirty = false;
    const apiReveal = form.querySelector(".tenoweb-os-reveal");
    if (apiReveal)
        apiReveal.addEventListener("click", () => {
            const input = document.getElementById("tenoweb-os-api-key"),
                visible = input.type === "password";
            input.type = visible ? "text" : "password";
            apiReveal.textContent = visible ? "پنهان کردن" : "نمایش";
            apiReveal.setAttribute("aria-pressed", String(visible));
        });
    const defaults = {
        NAME: "customer_first_name",
        FIRSTNAME: "customer_first_name",
        LASTNAME: "customer_last_name",
        FULLNAME: "customer_name",
        ORDERID: "order_number",
        ORDER_ID: "order_id",
        ORDERNUMBER: "order_number",
        ORDER_NUMBER: "order_number",
        TOTAL: "order_total",
        PRICE: "order_total",
        STATUS: "order_status",
        PHONE: "customer_phone",
        MOBILE: "customer_phone",
        DATE: "order_date",
        TIME: "order_time",
        SITENAME: "site_name",
        SITE_NAME: "site_name",
    };
    window.addEventListener("tenoweb:discard", () => {
        dirty = false;
    });
    function changed() {
        dirty = true;
        form.classList?.add("is-dirty");
        message.textContent = "تغییرات ذخیره نشده است.";
    }
    function filter() {
        let active = 0,
            visible = 0;
        const search = form.querySelector("#tenoweb-os-search").value.trim(),
            only = form.querySelector("#tenoweb-os-active-only").checked;
        form.querySelectorAll(".tenoweb-os-status").forEach((status) => {
            const count = status.querySelectorAll(
                    '[data-field="enabled"]:checked',
                ).length,
                badge = status.querySelector(".tenoweb-os-badge");
            badge.classList.toggle("is-active", count > 0);
            badge.textContent = count ? "فعال" : "غیرفعال";
            if (count) active++;
            status.hidden =
                !status.dataset.label.includes(search) || (only && !count);
            if (!status.hidden) visible++;
        });
        form.querySelector("#tenoweb-os-count").textContent =
            active.toLocaleString("en-US") + " وضعیت فعال";
        form.querySelector(".tenoweb-os-empty").hidden = visible > 0;
    }
    function syncRule(rule) {
        const enabled = rule.querySelector('[data-field="enabled"]').checked,
            fields = rule.querySelector(".tenoweb-os-rule-fields"),
            toggle = rule.querySelector('[data-field="enabled"]');
        fields.hidden = !enabled;
        toggle.setAttribute("aria-expanded", String(enabled));
        rule.classList.toggle("is-active", enabled);
        rule.classList.toggle("is-disabled", !enabled);
    }
    form.querySelectorAll(".tenoweb-os-rule").forEach(syncRule);
    form.querySelector('[type="submit"]').disabled = false;
    filter();
    form.addEventListener("input", (e) => {
        if (e.target.id === "tenoweb-os-search") {
            filter();
            return;
        }
        if (!e.target.matches(".tenoweb-os-order")) changed();
    });
    form.addEventListener("change", (e) => {
        if (e.target.id === "tenoweb-os-active-only") {
            filter();
            return;
        }
        if (e.target.matches(".tenoweb-os-source")) {
            const input = e.target
                    .closest("tr")
                    .querySelector(".tenoweb-os-value"),
                custom = e.target.value.startsWith("__");
            input.hidden = !custom;
            input.value = custom ? "" : e.target.value;
            if (custom) input.focus();
        }
        if (e.target.matches('[data-field="enabled"]')) {
            syncRule(e.target.closest(".tenoweb-os-rule"));
            filter();
        }
        if (!e.target.matches(".tenoweb-os-order")) changed();
    });
    form.addEventListener("submit", (e) => {
        for (const rule of form.querySelectorAll(".tenoweb-os-rule")) {
            if (!rule.querySelector('[data-field="enabled"]').checked) continue;
            const template = rule.querySelector('[data-field="template"]');
            if (
                !Number.isSafeInteger(Number(template.value)) ||
                Number(template.value) < 1
            ) {
                e.preventDefault();
                const status = rule.closest(".tenoweb-os-status");
                window.tenowebAdmin?.openPanel("rules");
                status.hidden = false;
                status.open = true;
                message.textContent =
                    "برای پیامک فعال، شناسه قالب معتبر (بزرگ‌تر از صفر) وارد کنید.";
                template.focus();
                return;
            }
            const invalid = Array.from(
                rule.querySelectorAll(".tenoweb-os-rows tr"),
            ).find(
                (row) =>
                    !row.querySelector(".tenoweb-os-name").value.trim() ||
                    !row.querySelector(".tenoweb-os-value").value.trim(),
            );
            if (invalid) {
                e.preventDefault();
                const status = rule.closest(".tenoweb-os-status");
                window.tenowebAdmin?.openPanel("rules");
                status.hidden = false;
                status.open = true;
                message.textContent =
                    "برای هر بخش پیامک، نام و اطلاعات موردنظر را انتخاب کنید.";
                invalid
                    .querySelector(
                        !invalid.querySelector(".tenoweb-os-name").value.trim()
                            ? ".tenoweb-os-name"
                            : ".tenoweb-os-source",
                    )
                    .focus();
                return;
            }
        }
        const data = {};
        form.querySelectorAll(".tenoweb-os-rule").forEach((rule) => {
            const status = rule.dataset.status;
            data[status] ||= {};
            data[status][rule.dataset.audience] = {
                enabled: rule.querySelector('[data-field="enabled"]').checked
                    ? 1
                    : 0,
                template: rule.querySelector('[data-field="template"]').value,
                text: rule.querySelector('[data-field="text"]').value,
                parameters: rows(rule),
            };
        });
        document.getElementById("tenoweb-os-json").value = JSON.stringify(data);
        dirty = false;
    });
    window.addEventListener("beforeunload", (e) => {
        if (dirty) {
            e.preventDefault();
            e.returnValue = "";
        }
    });
    form.addEventListener("click", async (e) => {
        const button = e.target.closest("button");
        if (!button) return;
        const rule = button.closest(".tenoweb-os-rule");
        function add(name = "") {
            if (rule.querySelectorAll(".tenoweb-os-rows tr").length >= 10) {
                message.textContent = "حداکثر 10 پارامتر مجاز است.";
                return null;
            }
            const fragment = document
                    .getElementById("tenoweb-os-row")
                    .content.cloneNode(true),
                row = fragment.querySelector("tr");
            row.querySelector(".tenoweb-os-name").value = name;
            const field = defaults[name.toUpperCase()];
            if (field) {
                row.querySelector(".tenoweb-os-source").value =
                    "{" + field + "}";
                row.querySelector(".tenoweb-os-value").value =
                    "{" + field + "}";
            }
            rule.querySelector(".tenoweb-os-rows").append(fragment);
            changed();
            return row;
        }
        if (button.matches(".tenoweb-os-copy")) {
            const source = rule
                .closest(".tenoweb-os-status")
                .querySelector('[data-audience="customer"]');
            ["template", "text"].forEach((field) => {
                rule.querySelector('[data-field="' + field + '"]').value =
                    source.querySelector('[data-field="' + field + '"]').value;
            });
            const target = rule.querySelector(".tenoweb-os-rows");
            target.replaceChildren();
            source.querySelectorAll(".tenoweb-os-rows tr").forEach((row) => {
                const clone = row.cloneNode(true);
                clone.querySelector(".tenoweb-os-source").value =
                    row.querySelector(".tenoweb-os-source").value;
                clone.querySelector(".tenoweb-os-name").value =
                    row.querySelector(".tenoweb-os-name").value;
                clone.querySelector(".tenoweb-os-value").value =
                    row.querySelector(".tenoweb-os-value").value;
                target.append(clone);
            });
            changed();
            rule.querySelector(".tenoweb-os-extract-status").textContent =
                "تنظیمات مشتری کپی شد. پیش‌نمایش بگیرید و ذخیره کنید.";
        }
        if (button.matches(".tenoweb-os-add"))
            add()?.querySelector(".tenoweb-os-name").focus();
        if (button.matches(".tenoweb-os-remove")) {
            button.closest("tr").remove();
            changed();
        }
        if (button.matches(".tenoweb-os-extract")) {
            const names = [
                    ...rule
                        .querySelector('[data-field="text"]')
                        .value.matchAll(/#([a-zA-Z0-9_]+)#/g),
                ].map((m) => m[1]),
                known = new Set(
                    rows(rule).map((row) => row.name.toLowerCase()),
                );
            let count = 0;
            names.forEach((name) => {
                if (!known.has(name.toLowerCase())) {
                    if (add(name)) {
                        known.add(name.toLowerCase());
                        count++;
                    }
                }
            });
            rule.querySelector(".tenoweb-os-extract-status").textContent =
                names.length
                    ? count
                        ? count.toLocaleString("en-US") +
                          " فیلد اضافه شد. گزینه‌های انتخاب‌شده را بررسی کنید."
                        : "همه فیلدهای متن قبلاً اضافه شده‌اند."
                    : "بخش متغیری پیدا نشد. متن قالب باید شامل #NAME# و موارد مشابه باشد.";
        }
        if (button.matches(".tenoweb-os-preview")) {
            const output = rule.querySelector(".tenoweb-os-result");
            if (!rule.querySelector(".tenoweb-os-order").value) {
                output.textContent = "شناسه یک سفارش موجود را وارد کنید.";
                rule.querySelector(".tenoweb-os-order").focus();
                return;
            }
            button.disabled = true;
            output.textContent = "در حال آماده‌سازی پیش‌نمایش…";
            try {
                const body = new URLSearchParams({
                    action: "tenoweb_order_sms_preview",
                    nonce: tenowebOrderSMS.nonce,
                    order: rule.querySelector(".tenoweb-os-order").value,
                    status: rule.dataset.status.replace(/^wc-/, ""),
                    parameters: JSON.stringify(rows(rule)),
                    text: rule.querySelector('[data-field="text"]').value,
                });
                const response = await fetch(tenowebOrderSMS.url, {
                    method: "POST",
                    credentials: "same-origin",
                    body,
                });
                let result;
                try {
                    result = await response.json();
                } catch (_) {
                    throw new Error("پاسخ سرور معتبر نیست. دوباره تلاش کنید.");
                }
                if (!result.success)
                    throw new Error(
                        result.data?.message || "پیش‌نمایش ناموفق بود.",
                    );
                output.textContent =
                    result.data.text ||
                    result.data.parameters
                        .map((p) => p.name + ": " + p.value)
                        .join("\n") ||
                    "این قالب پارامتری ندارد.";
            } catch (error) {
                output.textContent =
                    error instanceof TypeError
                        ? "ارتباط با سرور برقرار نشد."
                        : error.message;
            } finally {
                button.disabled = false;
            }
        }
    });
})();
