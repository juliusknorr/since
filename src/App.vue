<script setup>
import { ref, computed, onMounted, defineAsyncComponent } from 'vue'
import { read, write, count } from './api.js'

import NcColorPicker from '@nextcloud/vue/components/NcColorPicker'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcActions from '@nextcloud/vue/components/NcActions'
import NcActionButton from '@nextcloud/vue/components/NcActionButton'
import {
	translate as t,
	translatePlural as n,
	getLocale,
} from '@nextcloud/l10n'
const NcEmojiPicker = defineAsyncComponent(() =>
	import('@nextcloud/vue/components/NcEmojiPicker'),
)
const tabs = {
	Today: t('since', 'Today'),
	Upcoming: t('since', 'Upcoming'),
	Archive: t('since', 'Archive'),
}
const kinds = {
	Since: t('since', 'Since'),
	Until: t('since', 'Until'),
	Yearly: t('since', 'Yearly'),
	'Last time': t('since', 'Last time'),
}
const formatter = new Intl.DateTimeFormat(getLocale().replaceAll('_', '-'), {
	dateStyle: 'medium',
	timeZone: 'UTC',
})
const weekday = new Intl.DateTimeFormat(getLocale().replaceAll('_', '-'), {
	weekday: 'long',
	month: 'long',
	day: 'numeric',
	year: 'numeric',
	timeZone: 'UTC',
})
const number = new Intl.NumberFormat(getLocale().replaceAll('_', '-'))
function durationTokens(row) {
	return count(row.stats, row.format)
		.split(/(\d+)/)
		.filter(Boolean)
		.map((text) =>
			/^\d+$/.test(text)
				? { value: number.format(Number(text)), numeric: true }
				: { value: text },
		)
}
const formatDate = (date) => formatter.format(new Date(date))
const book = ref(null),
	tab = ref('Today'),
	draft = ref(),
	dialog = ref()
const busy = ref(false),
	error = ref(''),
	undo = ref(null)
const templates = [
	['🎂', t('since', 'Birthday'), 'Yearly'],
	['💛', t('since', 'Anniversary'), 'Yearly'],
	['🌿', t('since', 'Quit smoking'), 'Since'],
	['✈️', t('since', 'Trip'), 'Until'],
	['🪴', t('since', 'Water plants'), 'Last time'],
]
const rows = computed(() =>
	book.value.items
		.map((item, i) => ({ ...item, stats: book.value.stats[i], i }))
		.filter((x) => x.archived === (tab.value === 'Archive'))
		.sort((a, b) => Number(b.pinned) - Number(a.pinned)),
)
const upcoming = computed(() =>
	rows.value
		.filter((x) => x.stats.next)
		.sort((a, b) => a.stats.next.localeCompare(b.stats.next)),
)
function milestoneLabel(x) {
	if (x.kind === 'Yearly') return t('since', 'Anniversary')
	if (x.kind === 'Until')
		return x.stats.next === x.date ? t('since', 'Target date') : t('since', 'Reminder')
	const days = (Date.parse(x.stats.next) - Date.parse(x.history.at(-1) || x.date)) / 86400000
	return n('since', '%n day', '%n days', days)
}
async function load() {
	try {
		book.value = await read()
		error.value = ''
	} catch {
		error.value = t('since', 'Could not load counters. Please reload.')
	}
}
onMounted(() => {
	load()
	setInterval(async () => {
		if (!document.hidden && !busy.value && !dialog.value.open && !undo.value) {
			const previous = book.value
			const fresh = await read().catch(() => null)
			if (fresh && previous === book.value && !busy.value && !dialog.value.open)
				book.value = fresh
		}
	}, 60000)
})
function make(
	icon = '📅',
	title = '',
	kind = 'Since',
	date = book.value.today,
) {
	return {
		id: crypto.randomUUID(),
		format: 'days',
		icon,
		title,
		kind,
		date,
		note: '',
		color: '#208475',
		history: [],
		pinned: false,
		archived: false,
		notify: false,
		days: 0,
	}
}
function edit(item) {
	error.value = ''
	draft.value = { ...item }
	dialog.value.showModal()
}
async function save(items) {
	if (busy.value) return false
	busy.value = true
	try {
		book.value = await write(book.value.revision, items)
		undo.value = null
		error.value = ''
		dialog.value.close()
		return true
	} catch (e) {
		error.value =
			e.response?.status === 409
				? t(
						'since',
						'Another tab changed these counters. Reload before saving.',
					)
				: e.response?.status === 422
					? t(
							'since',
							'Check dates, titles and import format. Only countdowns can start in the future.',
						)
					: t('since', 'Save failed. Reload to check your changes.')
		return false
	} finally {
		busy.value = false
	}
}
function update(i, changes) {
	const list = [...book.value.items]
	list[i] = { ...list[i], ...changes }
	return save(list)
}
function submit() {
	const i = book.value.items.findIndex((x) => x.id === draft.value.id)
	if (i < 0) {
		save([...book.value.items, draft.value]).then((ok) => {
			if (ok) tab.value = 'Today'
		})
	} else update(i, draft.value)
}
function move(i, j) {
	const list = [...book.value.items]
	;[list[i], list[j]] = [list[j], list[i]]
	save(list)
}
async function reset(x) {
	if (!confirm(t('since', 'Record “{title}” for today?', { title: x.title })))
		return
	const before = book.value.items
	if (await update(x.i, { history: [...x.history, book.value.today] })) {
		undo.value = before
		setTimeout(() => {
			if (undo.value === before) undo.value = null
		}, 15000)
	}
}
function remove(x) {
	if (
		confirm(
			t('since', 'Permanently delete “{title}” and its history?', {
				title: x.title,
			}),
		)
	)
		save(book.value.items.filter((y) => y.id !== x.id))
}
function download() {
	const a = document.createElement('a')
	a.href = URL.createObjectURL(
		new Blob([JSON.stringify(book.value.items, null, 2)], {
			type: 'application/json',
		}),
	)
	a.download = 'since.json'
	a.click()
	setTimeout(() => URL.revokeObjectURL(a.href), 1000)
}
async function upload(e) {
	const file = e.target.files[0]
	e.target.value = ''
	if (!file) return
	try {
		if (file.size > 4000000) throw Error()
		const text = await file.text()
		const list = file.name.endsWith('.csv')
			? text
					.trim()
					.split(/\r?\n/)
					.filter((line) => !/^name,date$/i.test(line))
					.map((line) => {
						const [title, date, ...extra] = line.split(',')
						if (!date || extra.length) throw Error()
						return make(
							'📅',
							title,
							date > book.value.today ? 'Until' : 'Since',
							date,
						)
					})
			: JSON.parse(text)
		if (!Array.isArray(list)) throw Error()
		if (confirm(n('since', 'Add %n counter?', 'Add %n counters?', list.length)))
			await save([
				...book.value.items,
				...list.map((x) => ({ ...x, id: crypto.randomUUID() })),
			])
	} catch {
		error.value = t(
			'since',
			'Choose a Since JSON export or a simple name,date CSV.',
		)
	}
}
</script>
<template>
	<main>
		<header>
			<h2>Since</h2>
			<NcButton v-if="book" variant="primary" @click="edit(make())">{{
				t('since', 'New counter')
			}}</NcButton>
			<NcActions v-if="book" :aria-label="t('since', 'Import and export')">
				<NcActionButton @click="download">{{
					t('since', 'Export JSON')
				}}</NcActionButton>
				<NcActionButton @click="$refs.file.click()">{{
					t('since', 'Import JSON or CSV')
				}}</NcActionButton>
			</NcActions>
			<input
				ref="file"
				hidden
				type="file"
				accept=".json,.csv"
				@change="upload"
			/>
		</header>
		<p v-if="error" role="alert">{{ error }}</p>
		<template v-if="book">
			<nav>
				<NcButton
					v-for="(label, name) in tabs"
					:key="name"
					:variant="tab === name ? 'secondary' : 'tertiary'"
					:aria-pressed="tab === name"
					@click="tab = name"
					>{{ label }}</NcButton
				>
			</nav>
			<div v-if="undo" role="status">
				{{ t('since', 'Completion recorded') }}
				<NcButton @click="save(undo)">{{ t('since', 'Undo') }}</NcButton>
			</div>
			<template v-if="tab === 'Upcoming'">
				<p v-if="!upcoming.length">{{ t('since', 'No upcoming milestones') }}</p>
				<ul v-else class="upcoming">
					<li v-for="x in upcoming" :key="x.id">
						<span class="icon" aria-hidden="true">{{ x.icon }}</span>
						<div>
							<h3>{{ x.title }}</h3>
							<p>{{ milestoneLabel(x) }}</p>
						</div>
						<time :datetime="x.stats.next">{{ x.stats.due ? t('since', 'Today') : formatDate(x.stats.next) }}</time>
					</li>
				</ul>
			</template>
			<section v-else-if="!rows.length && tab === 'Today'">
				<h3>{{ t('since', 'What would you like to remember?') }}</h3>
				<NcButton
					v-for="preset in templates"
					:key="preset[1]"
					@click="edit(make(...preset))"
					>{{ preset[0] }} {{ preset[1] }}</NcButton
				>
			</section>
			<p v-else-if="!rows.length">{{ t('since', 'No archived counters') }}</p>
			<div v-else class="cards">
				<article
					v-for="(x, k) in rows"
					:key="x.id"
					:style="{ '--accent': x.color }"
				>
					<div class="heading">
						<span class="icon">{{ x.icon }}</span>
						<h3>
							{{ x.title }}
							<span v-if="x.pinned" :title="t('since', 'Pinned')">★</span>
						</h3>
						<NcActions
							:aria-label="t('since', 'Counter actions')"
						>
							<NcActionButton @click="edit(book.items[x.i])">{{
								t('since', 'Edit')
							}}</NcActionButton>
							<NcActionButton
								v-if="!x.archived"
								@click="update(x.i, { pinned: !x.pinned })"
								>{{
									x.pinned ? t('since', 'Unpin') : t('since', 'Pin')
								}}</NcActionButton
							>
							<NcActionButton
								v-if="rows[k - 1]?.pinned === x.pinned"
								@click="move(x.i, rows[k - 1].i)"
								>{{ t('since', 'Move up') }}</NcActionButton
							>
							<NcActionButton @click="update(x.i, { archived: !x.archived })">{{
								x.archived
									? t('since', 'Restore')
									: t('since', 'Archive counter')
							}}</NcActionButton>
							<NcActionButton v-if="x.archived" @click="remove(x)">{{
								t('since', 'Delete')
							}}</NcActionButton>
						</NcActions>
					</div>
					<strong
						:class="{ compact: x.format !== 'days' && x.stats.parts.y > 0 }"
					>
						<span
							v-for="(token, index) in durationTokens(x)"
							:key="index"
							:class="{ number: token.numeric }"
							>{{ token.value }}</span
						>
					</strong>
					<p>
						<template v-if="x.kind === 'Until' && x.stats.next === x.date">{{
							t('since', 'Time remaining')
						}}</template>
						<template v-else
							>{{ kinds[x.kind] }} ·
							{{ formatDate(x.history.at(-1) || x.date) }}</template
						>
					</p>
					<p v-if="x.note" class="note">{{ x.note }}</p>
					<details v-if="x.history.length">
						<summary>
							{{
								n('since', '%n completion', '%n completions', x.history.length)
							}}
						</summary>
						<p v-for="(d, i) in x.history" :key="i">
							{{ formatDate(d) }} ·
							{{
								n(
									'since',
									'%n day',
									'%n days',
									(Date.parse(d) - Date.parse(x.history[i - 1] || x.date)) /
										86400000,
								)
							}}
						</p>
					</details>
					<footer
						v-if="x.stats.next || (tab === 'Today' && x.kind === 'Last time')"
					>
						<span v-if="x.stats.next" class="milestone">
							<svg
								width="16"
								height="16"
								viewBox="0 0 24 24"
								fill="none"
								stroke="currentColor"
								stroke-width="1.8"
								stroke-linecap="round"
								aria-hidden="true"
							>
								<rect x="3" y="5" width="18" height="16" rx="3" />
								<path d="M7 3v4m10-4v4M3 10h18" />
							</svg>
							<template v-if="x.kind === 'Until' && x.stats.next === x.date">{{
								weekday.format(new Date(x.date))
							}}</template>
							<template v-else
								>{{
									x.kind === 'Yearly'
										? t('since', 'Anniversary')
										: t('since', 'Next milestone')
								}}
								· {{ formatDate(x.stats.next) }}</template
							>
						</span>
						<NcButton
							v-if="tab === 'Today' && x.kind === 'Last time'"
							@click="reset(x)"
							>{{ t('since', 'I did it') }}</NcButton
						>
					</footer>
				</article>
			</div>
		</template>
		<dialog id="since-editor" ref="dialog" :aria-label="t('since', 'Counter editor')">
			<form v-if="draft" :key="draft.id" @submit.prevent="submit">
				<h2>
					{{
						book.items.some((item) => item.id === draft.id)
							? t('since', 'Edit counter')
							: t('since', 'New counter')
					}}
				</h2>
				<div class="editor-body">
					<label
						>{{ t('since', 'Title')
						}}<input
							v-model.trim="draft.title"
							required
							maxlength="120"
							autofocus
					/></label>
					<div class="fields options">
						<label
							>{{ t('since', 'Type')
							}}<select v-model="draft.kind" :disabled="!!draft.history.length">
								<option v-for="(label, id) in kinds" :key="id" :value="id">
									{{ label }}
								</option>
							</select></label
						>
						<label
							>{{ t('since', 'Display as') }}
							<select v-model="draft.format">
								<option value="days">{{ t('since', 'Days') }}</option>
								<option value="months">
									{{ t('since', 'Months and days') }}
								</option>
								<option value="years">
									{{ t('since', 'Years, months and days') }}
								</option>
							</select>
						</label>
					</div>
					<label
						>{{ t('since', 'Start or target date')
						}}<input
							v-model="draft.date"
							type="date"
							min="1000-01-01"
							:max="
								draft.history[0] ||
								(draft.kind === 'Until' ? '9999-12-31' : book.today)
							"
							required
					/></label>
					<small>{{ t('since', 'The start date counts as day zero.') }}</small>
					<div class="fields appearance">
						<NcEmojiPicker container="#since-editor" @select="draft.icon = $event">
							<NcButton type="button">
								<template #icon><span aria-hidden="true">{{ draft.icon }}</span></template>
								{{ t('since', 'Icon') }}
							</NcButton>
						</NcEmojiPicker>
						<NcColorPicker v-model="draft.color" container="#since-editor">
							<NcButton type="button">
								<template #icon><span class="swatch" :style="{ backgroundColor: draft.color }" /></template>
								{{ t('since', 'Color') }}
							</NcButton>
						</NcColorPicker>
					</div>
					<details>
						<summary>{{ t('since', 'More options') }}</summary>
						<div class="extra">
							<label
								>{{ t('since', 'Note')
								}}<textarea v-model="draft.note" maxlength="2000" />
							</label>
							<label v-if="draft.kind !== 'Yearly'"
								>{{
									draft.kind === 'Until'
										? t('since', 'Days before target')
										: t('since', 'Extra milestone in days')
								}}<input
									v-model.number="draft.days"
									type="number"
									min="0"
									max="36500"
									required
							/></label>
							<label class="notify"
								><input v-model="draft.notify" type="checkbox" />
								{{ t('since', 'Notify on milestones') }}</label
							>
						</div>
					</details>
				</div>
				<p v-if="error" role="alert">{{ error }}</p>
				<footer>
					<NcButton @click="dialog.close()">{{ t('since', 'Cancel') }}</NcButton
					><NcButton variant="primary" type="submit" :disabled="busy">{{
						t('since', 'Save')
					}}</NcButton>
				</footer>
			</form>
		</dialog>
	</main>
</template>
<style scoped>
main {
	max-width: 1100px;
	margin: auto;
	padding: clamp(14px, 4vw, 48px);
	overflow-wrap: anywhere;
}
header,
nav,
footer,
.heading,
.fields,
section,
[role='status'] {
	display: flex;
	align-items: center;
	gap: 8px;
}
header > h2,
.heading h3 {
	margin: 0 auto 0 0;
}
h2 {
	font-size: 28px;
	line-height: 1.3;
	font-weight: 650;
	margin: 0;
}
h3 {
	font-size: 17px;
	font-weight: 600;
	line-height: 1.35;
}
nav {
	margin: 24px 0 12px;
	gap: 2px;
	flex-wrap: wrap;
}
.cards {
	display: grid;
	grid-template-columns: repeat(2, minmax(0, 1fr));
	gap: 20px;
	padding-top: 12px;
}
article,
section,
dialog {
	padding: 20px;
	border: 1px solid var(--color-border);
	border-radius: 20px;
	background: var(--color-main-background);
	color: var(--color-main-text);
}
section {
	flex-wrap: wrap;
	justify-content: center;
	padding: 48px 16px;
}
section h3 {
	width: 100%;
	text-align: center;
	margin-bottom: 12px;
}
article {
	display: flex;
	flex-direction: column;
	gap: 5px;
	padding: 22px 24px 16px;
	border-color: color-mix(in srgb, var(--accent) 15%, var(--color-border));
	background: radial-gradient(
			ellipse at top left,
			color-mix(in srgb, var(--accent) 10%, transparent),
			transparent 75%
		),
		var(--color-main-background);
	box-shadow: 0 3px 12px rgb(0 0 0 / 3%);
}
.heading {
	gap: 12px;
}
.heading h3 {
	min-width: 0;
}
.icon {
	display: grid;
	place-items: center;
	flex: none;
	width: 44px;
	height: 44px;
	font-size: 23px;
	border-radius: 15px;
	background: color-mix(
		in srgb,
		var(--accent) 15%,
		var(--color-main-background)
	);
}
h3 span {
	color: var(--color-text-maxcontrast);
	font-size: 13px;
}
strong {
	font-size: 20px;
	font-weight: 500;
	line-height: 1.15;
	margin-top: 14px;
	color: var(--color-text-maxcontrast);
}
.number {
	font-size: 46px;
	font-weight: 650;
	letter-spacing: -0.045em;
	color: var(--color-main-text);
	font-variant-numeric: tabular-nums;
}
strong.compact .number {
	font-size: 32px;
}
strong:not(:has(.number)) {
	font-size: 32px;
	color: var(--color-main-text);
}
.milestone {
	display: flex;
	align-items: center;
	gap: 7px;
	min-height: 34px;
}
.milestone svg {
	flex: none;
}
summary {
	cursor: pointer;
	color: var(--color-main-text);
}
details {
	margin-bottom: 12px;
}
details p {
	padding: 5px 0;
}
p,
footer {
	color: var(--color-text-maxcontrast);
}
.note {
	color: var(--color-main-text);
	white-space: pre-wrap;
}
article > p:last-of-type {
	margin-bottom: 14px;
}
footer {
	margin-top: auto;
	border-top: 1px solid var(--color-border);
	padding-top: 12px;
	justify-content: space-between;
	font-size: 13px;
	flex-wrap: wrap;
}
dialog {
	margin: auto;
	box-sizing: border-box;
	width: min(510px, 95vw);
	padding: 0;
	box-shadow: 0 20px 70px rgb(0 0 0 / 20%);
	max-height: 94dvh;
	overflow: visible;
}
dialog:not([open]) {
	display: none;
}
dialog::backdrop {
	background: #10182088;
}
form {
	display: flex;
	flex-direction: column;
	max-height: calc(94dvh - 2px);
}
.editor-body,
.extra {
	display: grid;
	grid-template-columns: minmax(0, 1fr);
	gap: 12px;
}
.editor-body {
	overflow: auto;
	overscroll-behavior: contain;
	padding: 4px 18px 12px;
}
.editor-body details {
	margin: 0;
}
.editor-body summary {
	line-height: 44px;
	font-weight: 600;
}
input:not([type='checkbox'], [type='file']),
textarea,
select {
	display: block;
	width: 100%;
	margin: 0;
}
.fields label {
	flex: 1;
}
[role='alert'] {
	color: var(--color-error-text);
}
form h2 {
	font-size: 22px;
	padding: 18px 18px 10px;
}
form label {
	font-size: 14px;
	font-weight: 500;
	min-width: 0;
}
form input:not([type='checkbox']),
form textarea,
form select {
	margin-top: 4px;
	border: 1px solid var(--color-border-maxcontrast);
	border-radius: 9px;
	min-width: 0;
	box-sizing: border-box;
	max-width: 100%;
	min-height: 44px;
	font-size: 16px;
	font-weight: 400;
}
form textarea {
	resize: vertical;
}
form input:focus,
form select:focus,
form textarea:focus {
	outline: 2px solid var(--color-primary-element);
	outline-offset: 1px;
}
form small {
	margin-top: -8px;
	color: var(--color-text-maxcontrast);
}
form .notify {
	display: flex;
	gap: 8px;
	align-items: center;
}
.notify input {
	margin: 0;
	accent-color: var(--color-primary-element);
	width: 18px;
	height: 18px;
}
form footer {
	flex-shrink: 0;
	justify-content: flex-end;
	padding: 12px 18px;
}
form > [role='alert'] {
	padding: 4px 18px;
}
form input[type='date']::-webkit-date-and-time-value {
	text-align: start;
}
.appearance {
	gap: 12px;
}
.swatch {
	width: 20px;
	height: 20px;
	border-radius: 50%;
	border: 1px solid var(--color-border-maxcontrast);
}
.upcoming {
	list-style: none;
	padding: 0;
}
.upcoming li {
	display: flex;
	align-items: center;
	gap: 12px;
	padding: 14px 0;
	border-bottom: 1px solid var(--color-border);
}
.upcoming div {
	min-width: 0;
}
.upcoming time {
	margin-inline-start: auto;
	white-space: nowrap;
	font-weight: 600;
}
.options label:last-child {
	flex: 1.7;
}
@media (max-width: 600px), (max-height: 700px) {
	dialog :deep(.v-popper__popper) {
		position: fixed !important;
		top: 50% !important;
		left: 50% !important;
		transform: translate(-50%, -50%) !important;
	}
	dialog :deep(.v-popper__inner) {
		max-width: 100vw;
		max-height: 94dvh;
		overflow: auto;
	}
	dialog :deep(.v-popper__arrow-container) {
		display: none;
	}
}
@media (max-width: 800px) {
	.cards {
		grid-template-columns: 1fr;
		gap: 14px;
	}
	article {
		padding: 16px 18px 12px;
	}
	strong {
		margin-top: 9px;
		font-size: 17px;
	}
	.number {
		font-size: 38px;
	}
	strong.compact .number {
		font-size: 26px;
	}
	header {
		gap: 4px;
	}
	nav {
		margin: 16px 0 6px;
	}
}
</style>
