const { test, expect } = require('../../utils/fixtures');
const { open, ready, expectToast, search, row, confirm } = require('../../utils/ui');

test.describe('Data quality', () => {
  test('a scan raises issues that can be resolved and ignored', async ({ page, data, uid }) => {
    test.setTimeout(180_000);

    const type = await data.entityType(uid);
    const records = [
      await data.record(type.code, `ONE-${uid}`),
      await data.record(type.code, `TWO-${uid}`),
    ];

    /* Required after the records exist, so both are now missing a value. */
    await data.field(type.id, 'title', 'text', { is_required: true });

    await open(page, 'quality?tab=completeness');
    await search(page, type.code);
    await confirm(page, row(page, type.name).locator('[data-masterdata-scan]'));
    await expectToast(page, /Quality scan of .* queued/);

    /* The scan runs on the queue worker. */
    await expect(async () => {
      await open(page, `records/record/${records[0].uuid}`);
      await expect(page.getByText(/^Data Quality \(\d+\)/)).toBeVisible({ timeout: 2000 });
    }).toPass({ timeout: 90_000, intervals: [3000] });

    await page.getByText(/^Data Quality/).click();
    await confirm(page, page.getByRole('button', { name: 'Resolve', exact: true }).first());
    await expectToast(page, 'Issue marked as resolved.');

    await open(page, `records/record/${records[1].uuid}`);
    await page.getByText(/^Data Quality/).click();
    await confirm(page, page.getByRole('button', { name: 'Ignore', exact: true }).first());
    await expectToast(page, 'Issue ignored.');
  });

  test('the trend of a type without snapshots says so in every range', async ({ page, data, uid }) => {
    const type = await data.entityType(uid);

    await open(page, `quality-dashboard?entity_type=${type.id}`);

    const ranges = page.locator('a[data-masterdata-days]');

    await expect(page.getByText(`Trend: ${type.name}`)).toBeVisible();
    await expect(page.getByText('No snapshots in this range yet.')).toBeVisible();

    const last = ranges.last();

    await expect(last).not.toHaveAttribute('aria-current', 'true');
    await last.click();

    await expect(last).toHaveAttribute('aria-current', 'true');
    await expect(page.getByText('No snapshots in this range yet.')).toBeVisible();
  });

  test('the quality dashboard shows its cards', async ({ page }) => {
    await open(page, 'quality-dashboard');

    await expect(page.getByRole('searchbox').first()).toBeVisible();
  });
});
