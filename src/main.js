/**
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { createApp } from 'vue'
import App from './App.vue'

// The template renders <div id="since">; the Vue app takes it over.
createApp(App).mount('#since')

// Replace the server-wide manifest with one scoped to this app.
import { generateUrl } from '@nextcloud/router'
const manifest = document.querySelector('link[rel="manifest"]')
if (manifest) manifest.href = generateUrl('/apps/since/manifest')
