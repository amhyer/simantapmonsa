import { expect, test } from '@playwright/test';

test.use({ storageState: 'playwright/.auth/admin.json' });

test.beforeEach(async ({ page }) => {
    await page.goto('/admin/users');
    await expect(page.getByRole('searchbox', { name: 'Cari pengguna' })).toHaveId('searchUser');
    await expect(page.locator('dialog.account-dialog')).toHaveCount(4);
});

async function checkKeyboard(page, dialog, trigger) {
    await expect(dialog).toBeVisible();
    const controls = dialog.locator('button:enabled:visible, input:enabled:visible, select:enabled:visible, textarea:enabled:visible, a[href]:visible');
    await controls.last().focus();
    await page.keyboard.press('Tab');
    await expect(controls.first()).toBeFocused();
    await page.keyboard.press('Shift+Tab');
    await expect(controls.last()).toBeFocused();
    await page.keyboard.press('Escape');
    await expect(dialog).toBeHidden();
    await expect(trigger).toBeFocused();
}

for (const [name, id] of [
    ['Tambah Pengguna', 'modal_pengguna'],
    ['Generate Semua Pengguna', 'modal_generate_semua'],
    ['Reset & Ekspor Massal', 'modalResetMassal'],
]) {
    test('Keyboard dialog ' + name, async ({ page }) => {
        const trigger = page.getByRole('button', { name, exact: true });
        const dialog = page.locator('#' + id);
        await trigger.press('Enter');
        if (id === 'modalResetMassal') {
            const cancel = dialog.getByRole('button', { name: 'Batal', exact: true });
            await expect(cancel).toBeFocused();
            await cancel.press('Enter');
            await expect(trigger).toBeFocused();
            await trigger.press('Enter');
            await expect(cancel).toBeFocused();
        }
        await checkKeyboard(page, dialog, trigger);
    });
}

test('Hasil reset mengembalikan fokus ke Reset Password di menu Opsi', async ({ page }) => {
    await page.route('**/admin/users/*/reset-password', route => route.fulfill({
        json: { success: true, message: 'Simulasi', password_baru: 'contoh' },
    }));
    const row = page.locator('.opsi-wrap').first();
    await row.getByRole('button', { name: 'Opsi' }).click();
    const trigger = row.getByRole('button', { name: 'Reset Password' });
    await trigger.press('Enter');
    await page.locator('#simantapConfirmOk').click();
    await checkKeyboard(page, page.locator('#modal_reset_pass'), trigger);
});

test('Escape hanya menutup dialog teratas', async ({ page }) => {
    const trigger = page.getByRole('button', { name: 'Tambah Pengguna', exact: true });
    await trigger.press('Enter');
    const outer = page.locator('#modal_pengguna');
    const previous = outer.getByRole('button', { name: 'Tutup dialog' });
    await previous.focus();
    await page.locator('#modalResetMassal').evaluate(dialog => dialog.showModal());
    await page.keyboard.press('Escape');
    await expect(page.locator('#modalResetMassal')).toBeHidden();
    await expect(outer).toBeVisible();
    await expect(previous).toBeFocused();
    await page.keyboard.press('Escape');
    await expect(trigger).toBeFocused();
});
