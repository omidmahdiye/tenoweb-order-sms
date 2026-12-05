/* Lightweight progressive controls. Native fields remain the source of truth. */
(() => {
    'use strict';
    const app = document.querySelector('.tw-app');
    if (!app) return;
    let serial = 0, current = null;
    const controls = new Map();
    const make = (tag, cls, text) => { const el = document.createElement(tag); if (cls) el.className = cls; if (text !== undefined) el.textContent = text; return el; };
    const button = (cls, text) => { const el = make('button', cls, text); el.type = 'button'; return el; };
    function labelFor(field) {
        return field.getAttribute('aria-label') || [...(field.labels || [])].map(l => [...l.childNodes].filter(n => n.nodeType === 3).map(n => n.textContent).join('')).join(' ').trim() || 'انتخاب گزینه';
    }
    function conceal(field, trigger) {
        field.classList.add('tw-native-control'); field.tabIndex = -1; field.setAttribute('aria-hidden', 'true');
        field.addEventListener('focus', () => trigger.focus());
        field.addEventListener('invalid', () => trigger.focus());
    }
    function popup(trigger, content) {
        content.id = 'tw-popup-' + (++serial); content.hidden = true;
        content.setAttribute('popover', 'manual'); app.append(content);
        trigger.setAttribute('aria-controls', content.id); trigger.setAttribute('aria-expanded', 'false');
        const api = {
            trigger, content,
            position() {
                const r = trigger.getBoundingClientRect(), gap = 6, pad = 12;
                const w = Math.min(innerWidth - pad * 2, Math.max(r.width, content.classList.contains('tw-calendar') ? 308 : 220));
                content.style.width = w + 'px';
                const below = innerHeight - r.bottom - pad - gap, above = r.top - pad - gap;
                const up = below < 240 && above > below;
                content.style.maxHeight = Math.max(100, Math.min(380, up ? above : below)) + 'px';
                content.style.left = Math.max(pad, Math.min(r.right - w, innerWidth - w - pad)) + 'px';
                content.style.top = (up ? Math.max(pad, r.top - content.offsetHeight - gap) : r.bottom + gap) + 'px';
            },
            open() {
                current?.close(); content.hidden = false;
                if (content.showPopover) content.showPopover();
                trigger.setAttribute('aria-expanded', 'true'); current = api; api.position();
            },
            close(focus = false) {
                if (content.hidePopover && content.matches(':popover-open')) content.hidePopover();
                content.hidden = true; trigger.setAttribute('aria-expanded', 'false'); trigger.removeAttribute('aria-activedescendant');
                if (current === api) current = null;
                if (focus) trigger.focus();
            }
        };
        return api;
    }
    document.addEventListener('pointerdown', e => { if (current && !current.content.contains(e.target) && !current.trigger.contains(e.target)) current.close(); });
    document.addEventListener('focusin', e => { if (current && !current.content.contains(e.target) && !current.trigger.contains(e.target)) current.close(); });
    document.addEventListener('keydown', e => { if (e.key === 'Escape' && current) { e.preventDefault(); e.stopPropagation(); current.close(true); } });
    window.addEventListener('resize', () => current?.close());
    document.addEventListener('scroll', e => { if (current && !current.content.contains(e.target)) current.position(); }, true);
    app.addEventListener('tenoweb:panel', () => current?.close());

    function enhanceSelect(select) {
        if (select.dataset.tenoEnhanced || select.multiple || select.size > 1) return;
        select.dataset.tenoEnhanced = 'select';
        const wrap = make('div', 'tw-select'), trigger = button('tw-control-trigger');
        const value = make('span'); trigger.append(value, make('span', 'tw-chevron'));
        trigger.setAttribute('role', 'combobox'); trigger.setAttribute('aria-haspopup', 'listbox'); trigger.setAttribute('aria-autocomplete', 'none');
        select.before(wrap); wrap.append(select, trigger); conceal(select, trigger);
        const list = make('div', 'tw-control-popup tw-select-menu'); list.setAttribute('role', 'listbox'); list.setAttribute('aria-label', labelFor(select));
        const pop = popup(trigger, list); let active = -1, typed = '', typedAt = 0;
        function options() { return [...select.options]; }
        function enabled(i) { const opt = select.options[i]; return opt && !opt.disabled && !opt.hidden && !(opt.parentElement.tagName === 'OPTGROUP' && opt.parentElement.disabled); }
        function mark(index) {
            active = index;
            list.querySelectorAll('[role=option]').forEach(el => el.classList.toggle('is-highlighted', Number(el.dataset.index) === active));
            const el = list.querySelector(`[data-index="${index}"]`);
            if (el) { trigger.setAttribute('aria-activedescendant', el.id); el.scrollIntoView({block:'nearest'}); }
        }
        function render() {
            value.textContent = select.selectedOptions[0]?.textContent || 'انتخاب کنید'; trigger.disabled = select.disabled;
            trigger.setAttribute('aria-label', labelFor(select) + ': ' + value.textContent);
            trigger.setAttribute('aria-required', String(select.required));
            trigger.setAttribute('aria-invalid', select.getAttribute('aria-invalid') || 'false');
            list.replaceChildren(); let group = null;
            options().forEach((opt, i) => {
                if (opt.hidden) return;
                const parent = opt.parentElement;
                if (parent.tagName === 'OPTGROUP' && parent !== group) { group = parent; list.append(make('div', 'tw-option-group', parent.label)); }
                const item = make('div', 'tw-select-option', opt.textContent); item.id = list.id + '-' + i; item.dataset.index = i;
                item.setAttribute('role','option'); item.setAttribute('aria-selected', String(opt.selected)); item.setAttribute('aria-disabled', String(!enabled(i)));
                list.append(item);
            });
            if (current === pop) { mark(select.selectedIndex); pop.position(); }
        }
        function open() { render(); pop.open(); mark(enabled(select.selectedIndex) ? select.selectedIndex : options().findIndex((_, i) => enabled(i))); }
        function choose(index) {
            if (!enabled(index)) return;
            const changed = select.selectedIndex !== index; select.selectedIndex = index; render(); pop.close(true);
            if (changed) { select.dispatchEvent(new Event('input',{bubbles:true})); select.dispatchEvent(new Event('change',{bubbles:true})); }
        }
        trigger.addEventListener('click', () => current === pop ? pop.close() : open());
        list.addEventListener('pointerdown', e => e.preventDefault());
        list.addEventListener('click', e => { const opt = e.target.closest('[data-index]'); if (opt) choose(Number(opt.dataset.index)); });
        trigger.addEventListener('keydown', e => {
            const keys = ['ArrowDown','ArrowUp','Home','End','Enter',' '];
            if (keys.includes(e.key)) {
                e.preventDefault();
                if (current !== pop) { open(); return; }
                if (e.key === 'Enter' || e.key === ' ') { choose(active); return; }
                const available = options().map((_,i)=>i).filter(enabled), at = available.indexOf(active);
                mark(e.key === 'Home' ? available[0] : e.key === 'End' ? available.at(-1) : available[Math.max(0, Math.min(available.length-1, at + (e.key === 'ArrowDown' ? 1 : -1)))]);
            } else if (e.key === 'Tab') pop.close();
            else if (e.key.length === 1 && !e.ctrlKey && !e.metaKey && !e.altKey) {
                typed = Date.now() - typedAt > 700 ? e.key : typed + e.key; typedAt = Date.now();
                if (current !== pop) open(); const i = options().findIndex((o,i) => enabled(i) && o.textContent.trim().toLocaleLowerCase().startsWith(typed.toLocaleLowerCase())); if (i >= 0) mark(i);
            }
        });
        select.addEventListener('change', render); select.addEventListener('input', render);
        select.form?.addEventListener('reset', () => setTimeout(render, 0));
        const observer = new MutationObserver(render);
        observer.observe(select,{subtree:true, childList:true, characterData:true, attributes:true, attributeFilter:['disabled','selected','label','hidden','aria-invalid','required']});
        controls.set(select, {pop, observer});
        render();
    }

    const dateFormat = new Intl.DateTimeFormat('fa-IR-u-ca-persian-nu-latn', {year:'numeric',month:'numeric',day:'numeric',timeZone:'UTC'});
    const monthFormat = new Intl.DateTimeFormat('fa-IR-u-ca-persian-nu-latn', {year:'numeric',month:'long',timeZone:'UTC'});
    const dayMs = 86400000;
    const iso = date => date.toISOString().slice(0,10);
    const parse = value => /^\d{4}-\d{2}-\d{2}$/.test(value) ? new Date(value+'T12:00:00Z') : null;
    const parts = date => Object.fromEntries(dateFormat.formatToParts(date).filter(p=>['year','month','day'].includes(p.type)).map(p=>[p.type,Number(p.value)]));
    const shift = (date, days) => new Date(date.getTime()+days*dayMs);
    const startMonth = date => shift(date,1-parts(date).day);
    const today = () => { const d = new Date(); return new Date(Date.UTC(d.getFullYear(),d.getMonth(),d.getDate(),12)); };
    function enhanceDate(input) {
        if (input.dataset.tenoEnhanced) return;
        input.dataset.tenoEnhanced = 'date';
        const trigger = button('tw-control-trigger tw-date-trigger'), text = make('span'), icon = make('span','tw-calendar-icon'); icon.setAttribute('aria-hidden','true');trigger.append(text, icon);
        input.after(trigger); conceal(input,trigger); trigger.setAttribute('aria-haspopup','dialog');
        const panel = make('div','tw-control-popup tw-calendar'); panel.setAttribute('role','dialog'); panel.setAttribute('aria-label','تقویم شمسی');
        const pop = popup(trigger,panel); controls.set(input, {pop}); let view = today(), focused = today();
        const head = make('div','tw-calendar-head'), prev = button('tw-calendar-nav','›'), next = button('tw-calendar-nav','‹'), heading = make('strong');
        prev.setAttribute('aria-label','ماه قبل'); next.setAttribute('aria-label','ماه بعد');heading.setAttribute('aria-live','polite');
        head.append(prev,heading,next); const weekdays=make('div','tw-calendar-weekdays');
        ['ش','ی','د','س','چ','پ','ج'].forEach((d,i)=>{const span=make('span','',d);span.title=['شنبه','یکشنبه','دوشنبه','سه‌شنبه','چهارشنبه','پنجشنبه','جمعه'][i];weekdays.append(span);});
        const grid=make('div','tw-calendar-days');grid.setAttribute('role','group');grid.setAttribute('aria-label','روزهای ماه');
        const foot=make('div','tw-calendar-footer'), now=button('tw-button tw-button--quiet','امروز'), clear=button('tw-button tw-button--quiet','پاک کردن'); foot.append(now,clear);panel.append(head,weekdays,grid,foot);
        function sync() { const date=parse(input.value); text.textContent=date?dateFormat.format(date):'انتخاب تاریخ'; trigger.setAttribute('aria-label',labelFor(input)+': '+text.textContent);trigger.disabled=input.disabled; }
        function render(focus=false) {
            heading.textContent=monthFormat.format(view);grid.replaceChildren(); const start=startMonth(view), offset=(start.getUTCDay()+1)%7, first=shift(start,-offset), month=parts(view).month;
            const nextStart=startMonth(shift(start,32)); const count=Math.ceil((offset+Math.round((nextStart-start)/dayMs))/7)*7;
            for(let i=0;i<count;i++) {
                const d=shift(first,i), key=iso(d), cell=button('tw-calendar-day',String(parts(d).day));cell.dataset.date=key;
                cell.setAttribute('aria-label',dateFormat.format(d));cell.setAttribute('aria-pressed',String(key===input.value));cell.tabIndex=key===iso(focused)?0:-1;
                if(parts(d).month!==month)cell.classList.add('is-outside');if(key===iso(today()))cell.setAttribute('aria-current','date');
                cell.disabled=!!((input.min&&key<input.min)||(input.max&&key>input.max));grid.append(cell);
            }
            pop.position();if(focus)grid.querySelector(`[data-date="${iso(focused)}"]`)?.focus({preventScroll:true});
        }
        function select(d) { input.value=d?iso(d):'';sync();input.dispatchEvent(new Event('input',{bubbles:true}));input.dispatchEvent(new Event('change',{bubbles:true}));pop.close(true); }
        function moveMonth(amount) { const first=startMonth(view); view=amount<0?shift(first,-1):shift(first,32);focused=startMonth(view);render(true); }
        trigger.addEventListener('click',()=> {if(current===pop){pop.close();return;}view=parse(input.value)||today();focused=view;pop.open();render(true);});
        prev.addEventListener('click',()=>moveMonth(-1));next.addEventListener('click',()=>moveMonth(1));now.addEventListener('click',()=>select(today()));clear.addEventListener('click',()=>select(null));
        grid.addEventListener('click',e=>{const cell=e.target.closest('[data-date]');if(cell&&!cell.disabled)select(parse(cell.dataset.date));});
        grid.addEventListener('keydown',e=>{
            const cell=e.target.closest('[data-date]');if(!cell)return;
            const d=parse(cell.dataset.date), delta={ArrowLeft:1,ArrowRight:-1,ArrowDown:7,ArrowUp:-7,Home:-((d.getUTCDay()+1)%7),End:6-((d.getUTCDay()+1)%7)};
            if(e.key==='PageUp'||e.key==='PageDown'){e.preventDefault();moveMonth(e.key==='PageUp'?-1:1);return;}
            if(e.key in delta){e.preventDefault();focused=shift(d,delta[e.key]);view=focused;render(true);}
        });
        panel.addEventListener('keydown',e=>{if(e.key!=='Tab')return;const all=[...panel.querySelectorAll('button:not(:disabled)')].filter(el=>el.tabIndex>=0);if(e.shiftKey&&document.activeElement===all[0]){e.preventDefault();all.at(-1).focus();}else if(!e.shiftKey&&document.activeElement===all.at(-1)){e.preventDefault();all[0].focus();}});
        input.addEventListener('change',sync);input.addEventListener('input',sync);input.form?.addEventListener('reset',()=>setTimeout(sync,0));sync();
    }
    // Display local log dates in Jalali; ISO data attributes continue to drive filtering.
    app.querySelectorAll('tr[data-date]').forEach(row=>{const cell=row.querySelector('td'),d=parse(row.dataset.date);if(cell&&d&&!Number.isNaN(d.getTime())){const time=cell.textContent.trim().slice(10);cell.textContent=dateFormat.format(d)+time;}});

    function enhancePhones(field) {
        const host=make('div','tw-phone-list'), row=make('div','tw-phone-entry'), input=make('input'), add=button('tw-button tw-button--secondary','افزودن'), list=make('ul','tw-phone-chips'), status=make('p','tw-phone-feedback');
        input.type='tel';input.inputMode='tel';input.dir='ltr';input.placeholder='09123456789';input.setAttribute('aria-label','شماره موبایل تیم فروش');status.id='tw-phone-feedback';status.setAttribute('role','status');input.setAttribute('aria-describedby',status.id);
        field.after(host);field.classList.add('tw-native-control');field.tabIndex=-1;field.setAttribute('aria-hidden','true');field.addEventListener('focus',()=>input.focus());
        row.append(input,add);host.append(row,list,status);
        const values=()=>field.value.trim().split(/[\s,،;]+/).filter(Boolean);
        const normalize=value=>{let v=value.replace(/[۰-۹]/g,c=>String('۰۱۲۳۴۵۶۷۸۹'.indexOf(c))).replace(/[٠-٩]/g,c=>String('٠١٢٣٤٥٦٧٨٩'.indexOf(c))).replace(/[()\s-]/g,'');v=v.replace(/^(\+98|0098|98)(?=9)/,'0');if(/^9\d{9}$/.test(v))v='0'+v;return /^09\d{9}$/.test(v)?v:null;};
        function render(){list.replaceChildren();values().forEach(phone=>{const item=make('li'),num=make('bdi','',phone),remove=button('tw-phone-remove','×');remove.setAttribute('aria-label','حذف '+phone);remove.addEventListener('click',()=>{field.value=values().filter(v=>v!==phone).join('\n');notify();input.focus();});item.append(num,remove);list.append(item);});}
        function notify(){render();field.dispatchEvent(new Event('input',{bubbles:true}));field.dispatchEvent(new Event('change',{bubbles:true}));}
        function addNumbers(raw=input.value){const candidates=raw.trim().split(/[\n,،;]+/).filter(Boolean).map(normalize);if(!candidates.length||candidates.some(v=>!v)){status.textContent='شماره موبایل معتبر وارد کنید.';input.setAttribute('aria-invalid','true');input.focus();return;}const before=values(),all=[...new Set([...before,...candidates])];field.value=all.join('\n');input.value='';input.removeAttribute('aria-invalid');status.textContent=all.length===before.length?'این شماره قبلاً اضافه شده است.':'شماره اضافه شد.';notify();input.focus();}
        add.addEventListener('click',()=>addNumbers());input.addEventListener('keydown',e=>{if(e.key==='Enter'){e.preventDefault();addNumbers();}});
        input.addEventListener('input',()=>{input.removeAttribute('aria-invalid');status.textContent='';});
        input.addEventListener('paste',e=>{const raw=e.clipboardData?.getData('text')||'';if(/[\n,،;]/.test(raw)){e.preventDefault();addNumbers(raw);}});
        field.form?.addEventListener('submit',e=>{if(input.value.trim()){e.preventDefault();addNumbers();status.textContent+=' دوباره ذخیره کنید.';}},true);
        field.addEventListener('input',render);field.form?.addEventListener('reset',()=>setTimeout(()=>{input.value='';status.textContent='';render();},0));render();
    }
    app.querySelectorAll('[data-phone-list]').forEach(enhancePhones);
    app.querySelectorAll('input[type=file]').forEach(input=>{
        const host=make('div','tw-file-control'),choose=button('tw-button tw-button--secondary','انتخاب فایل'),name=make('span','tw-file-name','فایل JSON را انتخاب کنید');
        input.after(host);host.append(choose,name);name.setAttribute('aria-live','polite');conceal(input,choose);choose.addEventListener('click',()=>input.click());input.addEventListener('change',()=>{name.textContent=input.files[0]?.name||'فایل JSON را انتخاب کنید';});
    });
    const scan=root=>{root.querySelectorAll('select').forEach(enhanceSelect);root.querySelectorAll('input[type=date]').forEach(enhanceDate);};scan(app);
    new MutationObserver(records => {
        records.forEach(record => record.addedNodes.forEach(node => {
            if (node.nodeType !== 1 || node.closest('.tw-control-popup')) return;
            if (node.tagName === 'SELECT') enhanceSelect(node);
            else if (!node.classList.contains('tw-select')) scan(node);
        }));
        controls.forEach(({pop, observer}, field) => {
            if (field.isConnected) return;
            pop.close(); pop.content.remove(); observer?.disconnect(); controls.delete(field);
        });
    }).observe(app,{subtree:true,childList:true});
    // Animate only disclosure content; cancel immediately when reduced motion is enabled.
    const reducedMotion = matchMedia('(prefers-reduced-motion: reduce)'), motions = new Set();
    reducedMotion.addEventListener('change', () => { if (reducedMotion.matches) { motions.forEach(a => a.cancel()); motions.clear(); } });
    app.addEventListener('toggle', e => {
        const el = e.target;
        if (el.tagName !== 'DETAILS') return;
        [...el.children].filter(c => c.tagName !== 'SUMMARY').forEach(child => {
            child.getAnimations().forEach(a => a.cancel());
            if (!el.open || reducedMotion.matches) return;
            const animation = child.animate([{opacity:0,transform:'translateY(-4px)'},{opacity:1,transform:'translateY(0)'}], {duration:180,easing:'ease-out'});
            motions.add(animation);
            animation.finished.then(() => motions.delete(animation), () => motions.delete(animation));
        });
    }, true);
})();
