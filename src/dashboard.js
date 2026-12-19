import { translate as t } from '@nextcloud/l10n'
import { read, count } from './api.js'
import { generateUrl } from '@nextcloud/router'
window.OCA.Dashboard.register('since', async (el) => {
	try {
		const { items, stats } = await read()
		items.forEach((item, i) => {
			if (item.archived || !item.pinned || el.children.length >= 5) return
			const link = document.createElement('a')
			link.href = generateUrl('/apps/since/')
			link.style.display = 'block'
			link.style.padding = '10px'
			link.textContent = [
				item.icon,
				item.title,
				'·',
				count(stats[i], item.format),
				stats[i].next && '→ ' + stats[i].next,
			]
				.filter(Boolean)
				.join(' ')
			el.append(link)
		})
		if (!el.children.length)
			el.textContent = t('since', 'Pin counters in Since to see them here.')
	} catch {
		el.textContent = t('since', 'Could not load Since.')
	}
})
