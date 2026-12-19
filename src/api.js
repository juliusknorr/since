import axios from '@nextcloud/axios'
import { generateUrl } from '@nextcloud/router'
const url = generateUrl('/apps/since/book')
export const read = async () => (await axios.get(url)).data
export const write = async (revision, items) =>
	(await axios.put(url, { revision, items })).data
import { translate as t, translatePlural as n } from '@nextcloud/l10n'
export const count = (days) =>
	days === 0
		? t('since', 'Today')
		: days < 0
			? n('since', '%n day overdue', '%n days overdue', -days)
			: n('since', '%n day', '%n days', days)
