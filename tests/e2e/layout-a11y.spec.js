import { expect, test } from '@playwright/test';

/**
 * Regresi otomasi layout bersama SIMANTAP (Audit UI P0, P2, P3, P5):
 * - Dropdown profil & notifikasi: ARIA state, mutually-exclusive, Escape + focus return
 * - Modal konfirmasi (`window.simantapConfirm`): focus trap Tab & restore fokus saat Escape
 * - Sidebar mobile pada viewport 360×800 & bebas horizontal overflow
 * - `prefers-reduced-motion: reduce`: fitur behavior tetap aktif, animasi reveal tidak menyembunyikan konten
 */
test.use({ storageState: 'playwright/.auth/admin.json' });

test('dropdown profil dan notifikasi mendukung ARIA, saling menutup, dan Escape mengembalikan fokus', async ({ page }) => {
    const response = await page.goto('/admin/dashboard', { waitUntil: 'load' });
    expect(response?.status()).toBe(200);

    const userBtn = page.locator('#userMenuBtn');
    const userPanel = page.locator('#userMenuPanel');
    const notifBtn = page.locator('#notifBtn');
    const notifPanel = page.locator('#notifPanel');

    await expect(userBtn).toHaveAttribute('aria-expanded', 'false');
    await expect(notifBtn).toHaveAttribute('aria-expanded', 'false');

    // Buka menu profil
    await userBtn.click();
    await expect(userBtn).toHaveAttribute('aria-expanded', 'true');
    await expect(userPanel).toBeVisible();

    // Tekan Escape menutup panel dan mengembalikan fokus ke tombol pemicu
    await page.keyboard.press('Escape');
    await expect(userBtn).toHaveAttribute('aria-expanded', 'false');
    await expect(userPanel).toBeHidden();
    await expect(userBtn).toBeFocused();

    // Buka notifikasi, lalu klik menu profil -> notifikasi otomatis tertutup
    await notifBtn.click();
    await expect(notifBtn).toHaveAttribute('aria-expanded', 'true');
    await expect(notifPanel).toBeVisible();

    await userBtn.click();
    await expect(notifBtn).toHaveAttribute('aria-expanded', 'false');
    await expect(notifPanel).toBeHidden();
    await expect(userBtn).toHaveAttribute('aria-expanded', 'true');
    await expect(userPanel).toBeVisible();

    await page.keyboard.press('Escape');
    await expect(userPanel).toBeHidden();
    await expect(userBtn).toBeFocused();
});

test('modal konfirmasi SIMANTAP melakukan focus trap dan mengembalikan fokus saat Escape', async ({ page }) => {
    await page.goto('/admin/dashboard', { waitUntil: 'load' });

    const trigger = page.locator('#userMenuBtn');
    await trigger.focus();

    const confirmPromise = page.evaluate(() => window.simantapConfirm('Hapus data pengujian ini?'));

    const modal = page.locator('#simantapConfirmModal');
    const okBtn = page.locator('#simantapConfirmOk');
    const cancelBtn = page.locator('#simantapConfirmCancel');

    await expect(modal).toBeVisible();
    await expect(okBtn).toBeFocused();

    // Tab dari tombol OK berputar ke tombol Batal (focus trap)
    await page.keyboard.press('Tab');
    await expect(cancelBtn).toBeFocused();

    // Shift+Tab dari tombol Batal kembali ke tombol OK
    await page.keyboard.press('Shift+Tab');
    await expect(okBtn).toBeFocused();

    // Escape menutup modal, mengembalikan false, dan memulihkan fokus ke pemicu
    await page.keyboard.press('Escape');
    await expect(modal).toBeHidden();
    expect(await confirmPromise).toBe(false);
    await expect(trigger).toBeFocused();
});

test('sidebar mobile 360x800 dapat dibuka-tutup tanpa overflow horizontal', async ({ page }) => {
    await page.setViewportSize({ width: 360, height: 800 });
    await page.goto('/admin/dashboard', { waitUntil: 'load' });

    const toggleBtn = page.locator('#sidebarToggleBtn');
    const sidebar = page.locator('#sidebar');
    const overlay = page.locator('#sidebarOverlay');

    await expect(toggleBtn).toBeVisible();
    await expect(toggleBtn).toHaveAttribute('aria-expanded', 'false');

    await expect(sidebar).toHaveJSProperty('inert', true);
    await toggleBtn.click();
    await expect(sidebar).toHaveJSProperty('inert', false);
    const close = page.locator('#sidebarClose');
    await expect(close).toBeFocused();
    await page.keyboard.press('Shift+Tab');
    await expect(sidebar.locator('.logout-btn')).toBeFocused();
    await page.keyboard.press('Tab');
    await expect(close).toBeFocused();
    await page.keyboard.press('Escape');
    await expect(toggleBtn).toBeFocused();
    await expect(sidebar).toHaveJSProperty('inert', true);
    await toggleBtn.click();
    await expect(sidebar).toHaveClass(/\bopen\b/);
    await expect(toggleBtn).toHaveAttribute('aria-expanded', 'true');

    await overlay.click({ position: { x: 340, y: 400 } });
    await expect(sidebar).not.toHaveClass(/\bopen\b/);
    await expect(toggleBtn).toHaveAttribute('aria-expanded', 'false');

    const overflow = await page.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth);
    expect(overflow).toBeLessThanOrEqual(2);
    for (const width of [320, 360, 390, 412, 768, 769, 1280]) {
        await page.setViewportSize({ width, height: 800 });
        await expect(sidebar).toHaveJSProperty('inert', width <= 768);
        expect(await page.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth), 'Lebar ' + width).toBeLessThanOrEqual(0);
    }
    await expect(sidebar).toHaveJSProperty('inert', false);
});

test('prefers-reduced-motion tetap menjalankan fitur fungsional UI tanpa menyembunyikan kartu', async ({ page }) => {
    await page.emulateMedia({ reducedMotion: 'reduce' });
    await page.goto('/admin/dashboard', { waitUntil: 'load' });

    // Kelompok behavior tetap aktif: tombol kembali ke atas & progress bar terpasang
    await expect(page.locator('#toTop')).toHaveCount(1);
    await expect(page.locator('#pageProgress')).toHaveCount(1);

    // Kelompok motion dilewati: tidak ada kartu yang diberi kelas .reveal tersembunyi
    const hiddenReveals = await page.locator('.reveal:not(.in)').count();
    expect(hiddenReveals).toBe(0);

    // Akordeon sidebar (<details.nav-submenu>) tetap menutup induk lain saat satu dibuka
    const submenus = page.locator('.sidebar-nav details.nav-submenu');
    const totalSubmenus = await submenus.count();
    if (totalSubmenus >= 2) {
        const first = submenus.nth(0);
        const second = submenus.nth(1);
        if (!(await first.evaluate((el) => el.open))) {
            await first.locator(':scope > summary').click();
        }
        await expect(first).toHaveJSProperty('open', true);

        await second.locator(':scope > summary').click();
        await expect(second).toHaveJSProperty('open', true);
        await expect(first).toHaveJSProperty('open', false);
    }
});
