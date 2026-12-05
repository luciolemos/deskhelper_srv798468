const { test, expect } = require('@playwright/test');
const { deskhelperBaseUrl, loginAsDeskhelperAdmin } = require('./helpers/deskhelper-auth');

async function openSidebar(page) {
  if (await page.evaluate(() => window.matchMedia('(max-width: 1100px)').matches)) {
    if (!await page.locator('.db-shell').evaluate(shell => shell.classList.contains('is-sidebar-open'))) {
      await page.locator('[data-sidebar-toggle]').click();
    }
    await expect.poll(async () => {
      const box = await page.locator('[data-sidebar]').boundingBox();
      return box ? Math.abs(box.x) : Infinity;
    }).toBeLessThanOrEqual(1);
  }
}

async function loginReader(page, browser, role, testInfo) {
  if (role === 'admin') {
    await loginAsDeskhelperAdmin(page);
    return;
  }
  const email = `docs-${role}-${testInfo.project.name}-${Date.now()}@example.test`;
  const password = 'documentation123';
  await page.goto(`${deskhelperBaseUrl}/register`);
  await page.locator('input[name="name"]').fill(`Leitor ${role}`);
  await page.getByLabel('E-mail').fill(email);
  await page.locator('select[name="rank"]').selectOption('Capitão');
  await page.locator('select[name="sector"]').selectOption('NPOR');
  await page.getByLabel('Telefone').fill('84999999999');
  await page.locator('input[name="password"]').fill(password);
  await page.locator('input[name="password_confirm"]').fill(password);
  await page.getByRole('button', { name: 'Cadastrar', exact: true }).click();
  await page.waitForURL(/\/register\/pending$/);

  const adminContext = await browser.newContext({ viewport: { width: 1440, height: 900 }, ignoreHTTPSErrors: true });
  try {
    const admin = await adminContext.newPage();
    await loginAsDeskhelperAdmin(admin);
    await admin.goto(`${deskhelperBaseUrl}/admin/users/pending?view=list`);
    const row = admin.locator('tr', { hasText: email });
    await row.locator('select[name="role"]').selectOption(role);
    await row.getByRole('button', { name: 'Aprovar', exact: true }).click();
    await admin.waitForURL(/\/admin\/users\/pending(?:\?.*)?$/);
  } finally {
    await adminContext.close();
  }
  await page.goto(`${deskhelperBaseUrl}/login`);
  await page.getByLabel('E-mail').fill(email);
  await page.getByLabel('Senha', { exact: true }).fill(password);
  await page.getByRole('button', { name: 'Entrar', exact: true }).click();
  await page.waitForURL(/\/app$/);
}

for (const [role, suffix, title, pageCount] of [
  ['admin', 'administrador', 'Guia do administrador', 20],
  ['operator', 'operador', 'Guia do operador', 8],
  ['user', 'usuario', 'Guia do usuário', 5],
]) {
  test(`${role} documentation menu, access and summaries work`, async ({ page, browser }, testInfo) => {
    test.setTimeout(120_000);
    const errors = [];
    page.on('pageerror', error => errors.push(error.message));
    await loginReader(page, browser, role, testInfo);
    await page.goto(`${deskhelperBaseUrl}/guide`);
    await expect(page).toHaveURL(`${deskhelperBaseUrl}/documentacao/guia-${suffix}`);
    await expect(page.getByRole('heading', { name: title, exact: true })).toBeVisible();
    const toggle = page.getByRole('button', { name: 'DOCUMENTAÇÃO', exact: true });
    const items = page.locator('#deskhelper-documentation-items');
    await openSidebar(page);
    await expect(toggle).toHaveAttribute('aria-expanded', 'true');
    await expect(items.locator('a')).toHaveCount(pageCount);
    await expect(items.locator('a').first()).toHaveText(title);
    await expect(page.locator('[data-sidebar] > nav > a[href$="/guide"]')).toHaveCount(0);
    await expect(page.locator('[data-sidebar] > nav > a[href$="/help"]')).toHaveCount(0);
    if (role !== 'admin') {
      await expect(items.locator('a[href$="/env"]')).toHaveCount(0);
      await expect(items.locator('a[href$="/guia-administrador"]')).toHaveCount(0);
    }
    if (role === 'operator') {
      await expect(items.getByRole('link', { name: 'Guia do usuário', exact: true })).toHaveCount(0);
    }
    await page.screenshot({ path: testInfo.outputPath(`documentation-${role}-menu.png`) });

    const topics = await items.locator('a').evaluateAll(links => links.map(link => ({ title: link.textContent.trim(), href: link.href })));
    for (const topic of topics) {
      await openSidebar(page);
      await items.getByRole('link', { name: topic.title, exact: true }).click();
      await expect(page).toHaveURL(topic.href);
      await expect(page.getByRole('heading', { name: topic.title, exact: true })).toBeVisible();
      await expect(toggle).toHaveAttribute('aria-expanded', 'true');
      await expect(items.locator('[aria-current="page"]')).toHaveText(topic.title);
      expect(await page.evaluate(() => document.documentElement.scrollWidth - window.innerWidth)).toBeLessThanOrEqual(1);

      const summary = page.getByRole('navigation', { name: 'Nesta página' });
      const link = summary.getByRole('link').last();
      const href = await link.getAttribute('href');
      await link.click();
      const heading = page.locator(href);
      await expect(heading).toBeInViewport();
      const box = await heading.boundingBox();
      const navbar = await page.locator('.db-navbar').boundingBox();
      expect(navbar.y).toBeCloseTo(0, 0);
      expect(box.y).toBeGreaterThanOrEqual(navbar.y + navbar.height - 1);
      if (topic.href.endsWith('indicadores-operador')) {
        await page.screenshot({ path: testInfo.outputPath('documentation-topbar-scrolled.png') });
      }
      await page.evaluate(() => window.scrollTo(0, 0));
      if (topic.href.endsWith(`guia-${suffix}`) || topic.href.endsWith('indicadores-operador')) {
        await page.screenshot({ path: testInfo.outputPath(`documentation-${topic.href.split('/').pop()}.png`), fullPage: true });
      }
    }
    if (role === 'operator') {
      await page.goto(`${deskhelperBaseUrl}/documentacao/indicadores-operador`);
      await expect(page.getByRole('heading', { name: 'Abertos no meu escopo', exact: true })).toBeVisible();
      await expect(page.locator('.dh-documentation article')).toContainText('criou ou que estão atribuídos a você');
    }
    await page.goto(`${deskhelperBaseUrl}/help`);
    await expect(page).toHaveURL(`${deskhelperBaseUrl}/documentacao/perguntas-${suffix}`);
    await openSidebar(page);
    await toggle.focus();
    await page.keyboard.press('Space');
    await expect(toggle).toHaveAttribute('aria-expanded', 'false');
    await page.keyboard.press('Enter');
    await expect(toggle).toHaveAttribute('aria-expanded', 'true');
    await page.reload();
    await expect(toggle).toHaveAttribute('aria-expanded', 'true');

    for (const path of ['/documentacao/env', '/admin/documentacao/env']) {
      await page.goto(`${deskhelperBaseUrl}${path}`);
      await expect(page).toHaveURL(role === 'admin' ? `${deskhelperBaseUrl}/documentacao/env` : `${deskhelperBaseUrl}/app`);
    }
    expect(errors).toEqual([]);
  });
}
