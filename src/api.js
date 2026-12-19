import axios from '@nextcloud/axios'
import { generateUrl } from '@nextcloud/router'
const url = generateUrl('/apps/since/book')
export const read = async () => (await axios.get(url)).data
export const write = async (revision, items) =>
	(await axios.put(url, { revision, items })).data
import { translate as t, translatePlural as n } from '@nextcloud/l10n'

export function count({ days, parts }, format = 'days') {
	if (!days) return t('since', 'Today')
	if (format === 'days') {
		return days < 0
			? n('since', '%n day overdue', '%n days overdue', -days)
			: n('since', '%n day', '%n days', days)
	}
	const years = format === 'years' ? parts.y : 0
	const months = parts.m + (parts.y - years) * 12
	const duration = [
		years && n('since', '%n year', '%n years', years),
		months && n('since', '%n month', '%n months', months),
		parts.d && n('since', '%n day', '%n days', parts.d),
	].filter(Boolean).join(', ')
	return days < 0 ? t('since', '{duration} overdue', { duration }) : duration
}
