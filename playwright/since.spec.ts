/**
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 *
 * UI tests for Since. They drive a real browser against a real Nextcloud,
 * which is the only way to catch what unit tests cannot: CSP violations, a script that
 * never loads, a route that redirects to the login page, a broken navigation entry.
 */

import { expect, test } from '@playwright/test'

const USER = process.env.NEXTCLOUD_USER ?? 'admin'
const PASSWORD = process.env.NEXTCLOUD_PASSWORD
if (!PASSWORD) throw new Error('Set NEXTCLOUD_PASSWORD for the disposable test account')

/**
 * Log in through the real login form once per test file and keep the session in the
 * browser context. Prefer this over faking cookies: it exercises the same path a user
 * takes, and it breaks loudly when login itself regresses.
 */
test.beforeEach(async ({ page }) => {
	await page.goto('apps/since/')
	await page.locator('#user').fill(USER)
	await page.locator('#password').fill(PASSWORD)
	await page.locator('button[type="submit"]').click()
	await page.waitForURL(/^[^?]*\/apps\/since\//)
})
test('track a completion, undo it and archive', async ({ page }) => {
	const click = (name: string) =>
		page.getByRole('button', { name, exact: true }).click()
	page.on('pageerror', (e) => console.log(e.message))
	await page.goto('apps/since/')
	const manifest = page.locator('link[rel=manifest]').first()
	await expect(manifest).toHaveAttribute('href', /since\/manifest$/)
	const response = await page.request.get(
		await manifest.evaluate((el: HTMLLinkElement) => el.href),
	)
	expect((await response.json()).start_url).toMatch(/apps\/since\/$/)
	await click('New counter')
	const title = 'Plants ' + Date.now()
	await page.getByLabel('Title', { exact: true }).fill(title)
	await page.getByRole('combobox', { name: 'Type' }).selectOption({ label: 'Last time' })
	await page.locator('dialog input[type=date]').fill('2000-01-01')
	await page.getByRole('combobox', { name: 'Display as' }).selectOption('years')
	await click('Save')
	const card = page.locator('article').filter({ hasText: title })
	await expect(card).toBeVisible()
	const action = async (label: string) => {
		await card.getByRole('button', { name: 'Counter actions' }).click()
		await page
			.getByText(label, { exact: true })
			.filter({ visible: true })
			.last()
			.click()
	}
	await expect(card.locator('strong')).toContainText('years')
	await action('Pin')
	await expect(card.locator('[title="Pinned"]')).toBeVisible()
	await action('Edit')
	await page.getByRole('combobox', { name: 'Display as' }).selectOption('months')
	await page.locator('dialog summary').click()
	await page.getByLabel('Note', { exact: true }).fill('Weekly watering')
	await click('Save')
	await expect(card.getByText('Weekly watering')).toBeVisible()
	await page.reload()
	await expect(card.locator('strong')).toContainText('months')
	await expect(card.locator('strong')).not.toContainText('years')
	page.on('dialog', (d) => d.accept())
	await card.getByText('I did it').click()
	await expect(card.getByText('1 completion')).toBeVisible()
	await click('Undo')
	await expect(card.locator('summary')).toHaveCount(0)
	await action('Archive counter')
	await expect(card).toHaveCount(0)
	await click('Archive')
	await action('Delete')
	await expect(card).toHaveCount(0)
})

test('fits a phone viewport', async ({ page }) => {
	await page.setViewportSize({ width: 375, height: 740 })
	await expect(page.locator('#since nav')).toBeVisible()
	if (process.env.TEST_GERMAN) await expect(page.getByText('Neuer Zähler')).toBeVisible()
	expect(
		await page
			.locator('#since')
			.evaluate((el) => el.scrollWidth <= el.clientWidth),
	).toBe(true)
	await expect(page.locator('#since nav button')).toHaveCount(3)
	await page.locator('#since header button').first().click()
	const dialog = page.locator('#since dialog')
	await expect(dialog).toBeVisible()
	await expect(dialog.locator('.appearance button')).toHaveCount(2)
	for (const width of [320, 375, 390]) {
		await page.setViewportSize({ width, height: 640 })
		for (const element of [dialog, dialog.locator('.editor-body')]) {
			expect(await element.evaluate((el) =>
				el.scrollWidth <= el.clientWidth && el.scrollHeight <= el.clientHeight,
			)).toBe(true)
		}
	}
	for (const trigger of await dialog.locator('.appearance button').all()) {
		await trigger.click()
		const picker = dialog.locator('.v-popper__inner:visible')
		await expect(picker).toBeInViewport({ ratio: 1 })
		await dialog.locator('h2').click()
		await expect(picker).toHaveCount(0)
	}
	await dialog.locator('summary').click()
	await expect(dialog.locator('textarea')).toBeVisible()
	await expect(dialog.locator('footer')).toBeInViewport({ ratio: 1 })
	expect(await dialog.locator('.editor-body').evaluate((el) =>
		el.scrollWidth <= el.clientWidth,
	)).toBe(true)
})

test('upcoming milestones use date order and exclude archived and expired counters', async ({ page }) => {
	const items = ['Later', 'Archived', 'Today', 'Expired'].map((title, i) => ({
		title, id: String(i), kind: 'Until', date: '2027-01-10', history: [],
		archived: i === 1, pinned: i === 0, icon: '📅', format: 'days',
	}))
	const stats = ['2027-01-10', '2027-01-02', '2027-01-01', null].map((next) => ({
		next, due: next === '2027-01-01', days: 0, parts: { y: 0, m: 0, d: 0 },
	}))
	await page.route('**/apps/since/book', route =>
		route.fulfill({ json: { today: '2027-01-01', items, stats } }),
	)
	await page.reload()
	await page.locator('#since nav button').nth(1).click()
	await expect(page.locator('#since .upcoming h3')).toHaveText(['Today', 'Later'])
})
