// Run with playwright-cli run-code --filename tests/admin-controls.browser.js,
// after opening tests/admin-controls.html through a local HTTP server.
async (page) => {
    const fail = message => { throw new Error(message); };
    await page.emulateMedia({reducedMotion:'reduce'});
    const select = page.locator('#choice'), trigger = page.locator('.tw-select .tw-control-trigger');
    await trigger.click(); await page.keyboard.press('ArrowDown'); await page.keyboard.press('Enter');
    if (await select.inputValue() !== 'optional') fail('Keyboard selection not synchronized');
    if (await page.locator('#fixture').evaluate(form => new FormData(form).get('choice')) !== 'optional') fail('Form transport changed');
    await trigger.click(); await page.keyboard.press('Home'); await page.keyboard.press('Escape');
    if (await select.inputValue() !== 'optional') fail('Escape changed the selection');
    await select.evaluate(el => el.disabled = true);
    await page.waitForFunction(() => document.querySelector('.tw-select .tw-control-trigger').disabled);
    await select.evaluate(el => el.disabled = false);
    await page.locator('[type=reset]').click();
    await page.waitForFunction(() => document.querySelector('.tw-select .tw-control-trigger').textContent.includes('الزامی'));
    const menus = await page.locator('.tw-select-menu').count();
    await page.evaluate(()=>{const el=document.createElement('select');el.id='dynamic-select';el.innerHTML='<option value="one">گزینه جدید</option>';document.querySelector('#fixture').append(el);});
    await page.waitForFunction(()=>document.querySelector('#dynamic-select')?.dataset.tenoEnhanced==='select');
    await page.locator('#dynamic-select').evaluate(el=>el.closest('.tw-select').remove());
    await page.waitForFunction(count=>document.querySelectorAll('.tw-select-menu').length===count,menus);
    const date=page.locator('#date'), dateTrigger=page.locator('.tw-date-trigger');
    for (const [iso,jalali] of [['2025-03-20','1403/12/30'],['2025-03-21','1404/1/1'],['2026-03-20','1404/12/29'],['2026-03-21','1405/1/1'],['2026-12-05','1405/9/14']]) {
        await date.evaluate((el,v)=>{el.value=v;el.dispatchEvent(new Event('change',{bubbles:true}));},iso);
        if (!(await dateTrigger.innerText()).includes(jalali)) fail('Calendar conversion failed: '+iso);
    }
    await date.evaluate(el=>{el.value='2025-03-20';el.dispatchEvent(new Event('change',{bubbles:true}));});
    await dateTrigger.click();await page.locator('[aria-label="ماه بعد"]').click();
    await page.locator('.tw-calendar-day[data-date="2025-03-21"]').click();
    if (await date.inputValue() !== '2025-03-21') fail('Calendar selection changed ISO date');
    const phone=page.locator('.tw-phone-entry input');
    await phone.fill('۰۹۱۲۱۱۱۲۲۳۳');await page.locator('.tw-phone-entry button').click();
    if (!(await page.locator('#phones').inputValue()).includes('09121112233')) fail('Persian input not normalized');
    await phone.fill('+989121112233');await page.locator('.tw-phone-entry button').click();
    if (await page.locator('.tw-phone-chips li').count() !== 2) fail('Duplicate phone added');
    await phone.fill('123');await page.locator('.tw-phone-entry button').click();
    if (await phone.getAttribute('aria-invalid') !== 'true') fail('Invalid phone accepted');
    await page.locator('[aria-label="حذف 09121112233"]').click();
    if (await page.locator('#phones').inputValue() !== '09123456789') fail('Phone removal changed other recipients');
    for (const mode of ['light','dark']) {
        await page.locator('.tw-app').evaluate((el,m)=>el.dataset.colorMode=m,mode);
        for (const width of [390,768,1440]) {
            await page.setViewportSize({width,height:900});await dateTrigger.click();
            const box=await page.locator('.tw-calendar').boundingBox();
            if (!box || box.x<0 || box.x+box.width>width+1) fail('Calendar outside viewport');
            await page.keyboard.press('ArrowLeft');await page.keyboard.press('Escape');
            if (await dateTrigger.getAttribute('aria-expanded') !== 'false') fail('Escape did not close calendar');
        }
    }
    await page.emulateMedia({reducedMotion:'no-preference'});
    await page.waitForFunction(()=>!matchMedia('(prefers-reduced-motion: reduce)').matches);
    await page.evaluate(()=>{window.tenoMotionCount=0;const original=Element.prototype.animate;Element.prototype.animate=function(...args){window.tenoMotionCount++;return original.apply(this,args);};});
    await page.locator('.tw-key-editor summary').click();
    await page.waitForFunction(()=>window.tenoMotionCount>0);
    const count=await page.evaluate(()=>window.tenoMotionCount);
    await page.emulateMedia({reducedMotion:'reduce'});
    await page.waitForFunction(()=>matchMedia('(prefers-reduced-motion: reduce)').matches);
    await page.locator('.tw-key-editor summary').click();await page.locator('.tw-key-editor summary').click();
    if(await page.evaluate(()=>window.tenoMotionCount)!==count)fail('Animation started despite reduced-motion preference');
    return 'Custom selects, reset, disabled state, form values, Jalali leap boundaries, phone normalization/deduplication and responsive popups passed.';
}
