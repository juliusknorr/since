<script setup>
import { ref, computed, onMounted } from 'vue'
import { read, write, count } from './api.js'

import NcButton from '@nextcloud/vue/components/NcButton'
import NcActions from '@nextcloud/vue/components/NcActions'
import NcActionButton from '@nextcloud/vue/components/NcActionButton'
import {
	translate as t,
	translatePlural as n,
	getLocale,
} from '@nextcloud/l10n'
const tabs = {
	Today: t('since', 'Today'),
	Statistics: t('since', 'Statistics'),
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
			<div>
				<h2>Since</h2>
				<p v-if="book">{{ formatDate(book.today) }}</p>
			</div>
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
			<section v-if="!rows.length && tab === 'Today'">
				<h3>{{ t('since', 'What would you like to remember?') }}</h3>
				<NcButton
					v-for="preset in templates"
					:key="preset[1]"
					@click="edit(make(...preset))"
					>{{ preset[0] }} {{ preset[1] }}</NcButton
				>
			</section>
			<p v-else-if="tab === 'Statistics'">
				{{
					t(
						'since',
						'Active counters: {total} · Completions: {done} · Milestones today: {due}',
						{
							total: rows.length,
							done: rows.reduce((n, x) => n + x.history.length, 0),
							due: rows.filter((x) => x.stats.due).length,
						},
					)
				}}
			</p>
			<p v-else-if="!rows.length">{{ t('since', 'No archived counters') }}</p>
			<div class="cards">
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
							v-if="tab !== 'Statistics'"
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
					<strong>{{ count(x.stats, x.format) }}</strong>
					<p>
						{{ kinds[x.kind] }} · {{ formatDate(x.history.at(-1) || x.date) }}
					</p>
					<p v-if="x.note" class="note">{{ x.note }}</p>
					<p v-if="tab === 'Statistics'">
						{{ t('since', '{y}y {m}m {d}d', x.stats.parts) }}
					</p>
					<details v-if="x.history.length" :open="tab === 'Statistics'">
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
					<footer v-if="x.stats.next || x.kind === 'Last time'">
						<span v-if="x.stats.next"
							>{{
								x.kind === 'Yearly'
									? t('since', 'Anniversary')
									: t('since', 'Next milestone')
							}}
							· {{ formatDate(x.stats.next) }}</span
						>
						<NcButton
							v-if="tab === 'Today' && x.kind === 'Last time'"
							@click="reset(x)"
							>{{ t('since', 'I did it') }}</NcButton
						>
					</footer>
				</article>
			</div>
		</template>
		<dialog ref="dialog" :aria-label="t('since', 'Counter editor')">
			<form v-if="draft" @submit.prevent="submit">
				<h2>{{ t('since', 'Counter') }}</h2>
				<label
					>{{ t('since', 'Title')
					}}<input
						v-model.trim="draft.title"
						required
						maxlength="120"
						autofocus
				/></label>
				<label
					>{{ t('since', 'Type')
					}}<select v-model="draft.kind" :disabled="!!draft.history.length">
						<option v-for="(label, id) in kinds" :key="id" :value="id">
							{{ label }}
						</option>
					</select></label
				>
				<label>{{ t('since', 'Display as') }}
					<select v-model="draft.format">
						<option value="days">{{ t('since', 'Days') }}</option>
						<option value="months">{{ t('since', 'Months and days') }}</option>
						<option value="years">{{ t('since', 'Years, months and days') }}</option>
					</select>
				</label>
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
				<div class="fields">
					<label
						>{{ t('since', 'Icon')
						}}<input v-model="draft.icon" maxlength="16" list="icons" /></label
					><datalist id="icons">
						<option v-for="preset in templates" :key="preset[0]">
							{{ preset[0] }}
						</option>
					</datalist>
					<label
						>{{ t('since', 'Color') }}<input v-model="draft.color" type="color"
					/></label>
				</div>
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
				<label
					><input v-model="draft.notify" type="checkbox" />
					{{ t('since', 'Notify on milestones') }}</label
				>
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
	max-width: 1080px;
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
header > div:first-child,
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
	grid-template-columns: repeat(auto-fill, minmax(min(295px, 100%), 1fr));
	gap: 16px;
	padding-top: 12px;
}
article,
section,
dialog {
	padding: 20px;
	border: 1px solid var(--color-border);
	border-radius: var(--border-radius-large, 16px);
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
	background: linear-gradient(
		135deg,
		color-mix(in srgb, var(--accent) 6%, transparent),
		transparent 70%
	);
}
.icon {
	display: grid;
	place-items: center;
	flex: none;
	width: 40px;
	height: 40px;
	font-size: 21px;
	border-radius: 14px;
	background: color-mix(in srgb, var(--accent) 14%, transparent);
}
h3 span {
	color: var(--color-text-maxcontrast);
	font-size: 13px;
}
strong {
	font-size: 34px;
	font-weight: 600;
	line-height: 1.2;
	margin-top: 18px;
	letter-spacing: -0.03em;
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
	width: min(420px, 95vw);
	max-height: 90dvh;
	overflow: auto;
}
dialog::backdrop {
	background: #10182088;
}
form {
	display: grid;
	gap: 10px;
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
</style>
