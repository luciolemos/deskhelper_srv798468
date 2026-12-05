const { test, expect } = require('@playwright/test');
const { deskhelperBaseUrl, loginAsDeskhelperAdmin } = require('./helpers/deskhelper-auth');

test('administrative bell shows severity, unique totals and matching ticket filters', async ({ page, context }, testInfo) => {
  test.skip(Boolean(process.env.DESKHELPER_BASE_URL), 'This scenario creates fixtures only on the isolated visual server.');
  test.setTimeout(90_000);
  page.setDefaultTimeout(15_000);
  const errors = [];
  page.on('pageerror', error => errors.push(error.message));
  await loginAsDeskhelperAdmin(page);
  const menu = page.locator('.db-notification-menu');
  const toggle = page.locator('.db-notification-toggle');
  await toggle.click();
  const initialTotal = Number((await menu.locator('.db-notification-header > span').innerText()).match(/\d+/)[0]);
  if (initialTotal === 0) {
    await expect(menu).toHaveAttribute('data-severity', 'neutral');
    await expect(menu.locator('.db-notification-badge')).toHaveCount(0);
    await expect(menu.getByText('Nenhuma pendência no momento.', { exact: true })).toBeVisible();
  }

  const email = `notification.${testInfo.project.name}.${Date.now()}@example.test`;
  // Use a separate unauthenticated session for registration.
  const registrationContext = await context.browser().newContext({ ignoreHTTPSErrors: true });
  const registrationPage = await registrationContext.newPage();
  registrationPage.setDefaultTimeout(15_000);
  try {
    await registrationPage.goto(`${deskhelperBaseUrl}/register`);
    await registrationPage.locator('[name="name"]').fill('Cadastro Notificações');
    await registrationPage.getByLabel('E-mail').fill(email);
    await registrationPage.locator('[name="rank"]').selectOption('Capitão');
    await registrationPage.locator('[name="sector"]').selectOption('NPOR');
    await registrationPage.getByLabel('Telefone').fill('84999999999');
    await registrationPage.locator('input[name="password"]').fill('test-password');
    await registrationPage.locator('input[name="password_confirm"]').fill('test-password');
    await registrationPage.getByRole('button', { name: 'Cadastrar', exact: true }).click();
    await expect(registrationPage).toHaveURL(/\/register\/pending$/);
  } finally {
    await registrationContext.close().catch(() => {});
  }

  await page.goto(`${deskhelperBaseUrl}/tickets/new`);
  await page.locator('input[name="title"]').fill(`Alerta prioritário ${testInfo.project.name}`);
  await page.locator('[name="category_id"]').selectOption({ index: 1 });
  await page.locator('[name="priority"]').selectOption('high');
  await page.locator('[name="request_sector"]').selectOption('NPOR');
  await page.locator('textarea[name="description"]').fill('Teste do sininho administrativo e dos filtros.');
  await page.getByRole('button', { name: 'Abrir ticket', exact: true }).click();
  await expect(page).toHaveURL(/\/tickets\/\d+$/);
  const ticketUrl = page.url();
  await toggle.click();
  await expect(menu).toHaveAttribute('data-severity', 'critical');
  await expect(menu.locator('.db-notification-header > span')).toHaveText(`${initialTotal + 2} no total`);
  await expect(menu.locator('.db-notification-item')).toHaveCount(4);
  expect(await menu.locator('.db-notification-item').evaluateAll(items => items.map(item => item.dataset.severity)))
    .toEqual(['critical', 'warning', 'info', 'neutral']);
  await expect(menu.locator('.db-notification-note')).toContainText('conta uma única vez');
  await expect(toggle).toHaveCSS('color', 'rgb(185, 28, 28)');
  await expect(menu.locator('[data-severity="warning"] .db-notification-item-title')).toHaveCSS('color', 'rgb(161, 98, 7)');
  await expect(menu.locator('[data-severity="info"] .db-notification-item-title')).toHaveCSS('color', 'rgb(29, 78, 216)');
  const panel = menu.locator('.db-notification-panel');
  const box = await panel.boundingBox();
  expect(box.x).toBeGreaterThanOrEqual(0);
  expect(box.x + box.width).toBeLessThanOrEqual(testInfo.project.use.viewport.width);
  expect(box.y + box.height).toBeLessThanOrEqual(testInfo.project.use.viewport.height);
  await expect(menu.getByRole('link', { name: 'Aprovar usuários', exact: true })).toBeVisible();
  await page.screenshot({ path: testInfo.outputPath('notifications.png') });

  const high = menu.locator('.db-notification-item[data-severity="critical"]');
  const highCount = Number(await high.locator('.db-notification-item-count').innerText());
  await high.focus();
  await page.keyboard.press('Escape');
  await expect(menu).not.toHaveAttribute('open', '');
  await expect(toggle).toBeFocused();
  await page.keyboard.press('Enter');
  await expect(panel).toBeVisible();
  await high.click();
  await expect(page).toHaveURL(/status=active&priority=high/);
  await expect(page.locator('#tickets-filters [name="status"]')).toHaveValue('active');
  await expect(page.locator('#tickets-filters [name="priority"]')).toHaveValue('high');
  await expect(page.locator('.dh-list-controls__summary')).toContainText(`de ${highCount} ticket(s)`);

  await toggle.click();
  const unassigned = menu.locator('.db-notification-item[data-severity="warning"]');
  const unassignedCount = Number(await unassigned.locator('.db-notification-item-count').innerText());
  await unassigned.click();
  await expect(page.locator('#tickets-filters [name="assigned"]')).toHaveValue('unassigned');
  await page.getByRole('button', { name: 'Filtrar', exact: true }).click();
  await expect(page).toHaveURL(/assigned=unassigned/);
  await page.locator('[name="per_page"]').selectOption('5');
  await expect(page).toHaveURL(/per_page=5/);
  await expect(page.locator('#tickets-filters [name="assigned"]')).toHaveValue('unassigned');
  await expect(page.locator('.dh-list-controls__summary')).toContainText(`de ${unassignedCount} ticket(s)`);
  expect(await page.evaluate(() => document.documentElement.scrollWidth - innerWidth)).toBeLessThanOrEqual(1);

  await page.goto(ticketUrl);
  await page.locator('[name="status"]').selectOption('resolved');
  await page.getByRole('button', { name: 'Salvar fluxo', exact: true }).click();
  await expect(page).toHaveURL(/\/tickets\?view=list$/);
  await toggle.click();
  await expect(menu.locator('.db-notification-header > span')).toHaveText(`${initialTotal + 1} no total`);
  if (initialTotal === 0) {
    await expect(menu).toHaveAttribute('data-severity', 'warning');
    await expect(toggle).toHaveCSS('color', 'rgb(161, 98, 7)');
    await expect(menu.locator('.db-notification-item')).toHaveCount(1);
    await expect(menu.locator('.db-notification-item')).toHaveAttribute('data-severity', 'info');
  }
  await menu.getByRole('link', { name: 'Aprovar usuários', exact: true }).click();
  const row = page.locator('tr', { hasText: email });
  await expect(row).toBeVisible();
  await row.getByRole('button', { name: 'Aprovar', exact: true }).click();
  await expect(page).toHaveURL(/\/admin\/users\/pending(?:\?.*)?$/);
  await toggle.click();
  await expect(menu.locator('.db-notification-header > span')).toHaveText(`${initialTotal} no total`);
  if (initialTotal === 0) {
    await expect(menu.locator('.db-notification-badge')).toHaveCount(0);
    await expect(menu.getByText('Nenhuma pendência no momento.', { exact: true })).toBeVisible();
  }
  await page.locator('.db-user-menu-toggle').click();
  await expect(menu).not.toHaveAttribute('open', '');
  await expect(page.locator('.db-user-menu')).toHaveAttribute('open', '');
  expect(errors).toEqual([]);
});
