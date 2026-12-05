const { test, expect } = require('@playwright/test');
const { deskhelperBaseUrl, loginAsDeskhelperAdmin } = require('./helpers/deskhelper-auth');

test('administrator creates categories and controls their availability for tickets', async ({ page }, testInfo) => {
  const name = `Telefonia e comunicação ${testInfo.project.name}`;
  const inactiveName = `Videoconferência ${testInfo.project.name}`;
  await loginAsDeskhelperAdmin(page);
  await page.goto(`${deskhelperBaseUrl}/admin/categories?view=indicators`);
  await page.getByRole('link', { name: 'Nova categoria', exact: true }).click();
  await expect(page).toHaveURL(/\/admin\/categories\/new$/);
  await expect(page.getByRole('heading', { name: 'Nova categoria', exact: true })).toBeVisible();
  await expect(page.locator('.db-menu-item.is-active')).toHaveCount(1);
  await expect(page.locator('.db-menu-item.is-active')).toHaveText('Categorias de solicitação · Lista');
  await expect(page.getByLabel('Ativa', { exact: true })).toHaveValue('1');
  expect(await page.evaluate(() => document.documentElement.scrollWidth - innerWidth)).toBeLessThanOrEqual(1);

  const back = await page.getByRole('link', { name: 'Voltar às categorias' }).boundingBox();
  const submit = await page.getByRole('button', { name: 'Criar categoria' }).boundingBox();
  if (testInfo.project.use.viewport.width <= 700) {
    expect(submit.y).toBeGreaterThanOrEqual(back.y + back.height);
    expect(Math.abs(submit.width - back.width)).toBeLessThanOrEqual(1);
  } else {
    expect(Math.abs(submit.y - back.y)).toBeLessThanOrEqual(1);
    expect(submit.x).toBeGreaterThanOrEqual(back.x + back.width);
  }
  const order = await page.getByLabel('Ordem', { exact: true }).boundingBox();
  const active = await page.getByLabel('Ativa', { exact: true }).boundingBox();
  expect(order.height).toBeGreaterThanOrEqual(42);
  expect(active.height).toBeGreaterThanOrEqual(42);
  if (testInfo.project.use.viewport.width > 820) {
    expect(Math.abs(order.y - active.y)).toBeLessThanOrEqual(1);
  }
  await page.screenshot({ path: testInfo.outputPath('nova-categoria.png'), fullPage: true });

  await page.getByLabel('Nome da categoria', { exact: true }).fill(name);
  await page.getByLabel('Ordem', { exact: true }).fill('65');
  await page.getByRole('button', { name: 'Criar categoria' }).click();
  await expect(page).toHaveURL(/\/admin\/categories\?view=list&q=/);
  await expect(page.locator('.dh-categories-table input[name="label"]')).toHaveValue(name);
  await expect(page.locator('.dh-categories-table input[name="sort_order"]')).toHaveValue('65');
  await expect(page.getByRole('link', { name: 'Nova categoria', exact: true })).toBeVisible();

  await page.goto(`${deskhelperBaseUrl}/tickets/new`);
  await expect(page.locator('#ticket-category option').filter({ hasText: name })).toHaveCount(1);
  await page.locator('#ticket-category').selectOption({ label: name });

  await page.goto(`${deskhelperBaseUrl}/admin/categories/new`);
  await page.getByLabel('Nome da categoria', { exact: true }).fill(name);
  await page.getByLabel('Ordem', { exact: true }).fill('77');
  await page.getByLabel('Ativa', { exact: true }).selectOption('0');
  await page.getByRole('button', { name: 'Criar categoria' }).click();
  await expect(page.getByText('Já existe uma categoria com esse nome ou um nome equivalente.')).toBeVisible();
  await expect(page.getByLabel('Nome da categoria', { exact: true })).toHaveValue(name);
  await expect(page.getByLabel('Ordem', { exact: true })).toHaveValue('77');
  await expect(page.getByLabel('Ativa', { exact: true })).toHaveValue('0');

  await page.getByLabel('Nome da categoria', { exact: true }).fill(inactiveName);
  await page.getByRole('button', { name: 'Criar categoria' }).click();
  await expect(page).toHaveURL(/\/admin\/categories\?view=list&q=/);
  const categoryListUrl = page.url();
  await page.goto(`${deskhelperBaseUrl}/tickets/new`);
  await expect(page.locator('#ticket-category option').filter({ hasText: inactiveName })).toHaveCount(0);

  await page.goto(categoryListUrl);
  await page.locator('.dh-categories-table select[name="active"]').selectOption('1');
  await page.getByRole('button', { name: 'Salvar', exact: true }).click();
  await expect(page).toHaveURL(/\/admin\/categories$/);
  await page.goto(`${deskhelperBaseUrl}/tickets/new`);
  await expect(page.locator('#ticket-category option').filter({ hasText: inactiveName })).toHaveCount(1);
});
