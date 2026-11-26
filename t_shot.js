/* 临时截图脚本：登录页 + 后台 side_top 布局（验证后删除） */
const puppeteer = require('puppeteer-core');
const CHROME = 'C:/Program Files/Google/Chrome/Application/chrome.exe';
const OUT = process.env.TEMP;

(async () => {
    const browser = await puppeteer.launch({
        executablePath: CHROME,
        headless: 'new',
        args: ['--no-sandbox', '--disable-gpu', '--force-device-scale-factor=1']
    });
    const page = await browser.newPage();
    await page.setViewport({width: 1440, height: 900});
    const errors = [];
    page.on('pageerror', e => errors.push('pageerror: ' + e.message));
    page.on('console', m => { if (m.type() === 'error') errors.push('console: ' + m.text()); });

    // 1) 登录页
    await page.goto('http://127.0.0.1:8999/admin/login/index', {waitUntil: 'networkidle2', timeout: 60000});
    await new Promise(r => setTimeout(r, 1200));
    await page.screenshot({path: OUT + '/fa_login.png'});

    // 2) 登录
    await page.type('#username', 'admin');
    await page.type('#password', '123456');
    await Promise.all([
        page.click('#login-submit'),
        page.waitForNavigation({waitUntil: 'networkidle2', timeout: 60000}).catch(() => {})
    ]);
    await new Promise(r => setTimeout(r, 3000));
    console.log('URL after login:', page.url());
    await page.screenshot({path: OUT + '/fa_layout.png'});

    // 3) 顶部一级菜单数量与切换
    const tops = await page.$$('#fa-top-menu > li');
    console.log('top menus:', tops.length);
    if (tops.length > 2) {
        await tops[2].click();
        await new Promise(r => setTimeout(r, 900));
        await page.screenshot({path: OUT + '/fa_layout_group.png'});
    }

    // 4) 点击侧栏第一个可打开项，开标签页
    const sideLinks = await page.$$('#fa-menu dd[data-url] > a, #fa-menu > li[data-url] > a');
    let opened = false;
    for (const a of sideLinks) {
        const url = await page.evaluate(el => el.parentElement.getAttribute('data-url'), a);
        if (!url) continue;
        await a.click();
        opened = true;
        break;
    }
    await new Promise(r => setTimeout(r, 2500));
    console.log('side link opened:', opened, 'tabs:', await page.$$eval('#fa-tabs .fa-tab', els => els.map(e => e.textContent.trim())));
    await page.screenshot({path: OUT + '/fa_layout_tab.png'});

    // 5) 布局设置页
    await page.click('#fa-layout-setting');
    await new Promise(r => setTimeout(r, 2500));
    await page.screenshot({path: OUT + '/fa_layout_setting.png'});

    console.log('errors:', errors.length ? errors.slice(0, 10) : 'none');
    await browser.close();
})().catch(e => { console.error('FAIL', e.message); process.exit(1); });