(() => {
  'use strict'

  const options = Joomla.getOptions('com_getaddshare') || {}
  const root = document.querySelector('[data-getaddshare-module="1"]')
  const frame = root ? root.querySelector('iframe') : null
  const recipientInput = document.getElementById('getaddshare-recipient')

  if (!(root instanceof HTMLElement) || !(frame instanceof HTMLIFrameElement) || !options.saveUrl) return

  let state = options.state && typeof options.state === 'object' ? options.state : {}
  const frameOrigin = new URL(frame.src, window.location.href).origin
  const locale = options.locale || 'en'

  const notify = (type, text) => {
    if (window.Joomla && typeof Joomla.renderMessages === 'function') {
      Joomla.renderMessages({ [type]: [text] })
    }
  }

  const reply = (ok) => {
    frame.contentWindow?.postMessage({ type: 'getaddshare:saved', ok }, frameOrigin)
  }

  window.addEventListener('message', async (event) => {
    if (event.source !== frame.contentWindow || event.origin !== frameOrigin) return
    const message = event.data
    if (!message || typeof message !== 'object') return

    if (message.type === 'getaddshare:ready') {
      frame.contentWindow?.postMessage({ type: 'getaddshare:init', state, locale, independentWidgets: true }, frameOrigin)
      return
    }

    if (message.type === 'getaddshare:studio-resize' && Number.isFinite(Number(message.height))) {
      frame.style.height = `${Math.min(4000, Math.max(480, Math.ceil(Number(message.height))))}px`
      return
    }

    if (message.type !== 'getaddshare:save') return

    if (!message.state || typeof message.state !== 'object' || !message.widgets || typeof message.widgets !== 'object') {
      reply(false)
      return
    }

    if (options.canSave !== true) {
      notify('error', Joomla.Text._('COM_GETADDSHARE_SAVE_FAILED'))
      reply(false)
      return
    }

    if (message.widgets.contact?.enabled === true && recipientInput instanceof HTMLInputElement && !recipientInput.reportValidity()) {
      reply(false)
      return
    }

    const body = new FormData()
    body.append('state', JSON.stringify(message.state))
    body.append('widgets', JSON.stringify(message.widgets))
    body.append('recipient', recipientInput instanceof HTMLInputElement ? recipientInput.value.trim() : '')
    body.append(options.token, '1')

    try {
      const response = await fetch(options.saveUrl, {
        method: 'POST',
        body,
        credentials: 'same-origin',
        headers: { 'X-Requested-With': 'XMLHttpRequest' },
      })
      const result = await response.json().catch(() => null)
      const ok = response.ok && result?.success === true

      if (ok) state = message.state
      notify(ok ? 'message' : 'error', Joomla.Text._(ok ? 'COM_GETADDSHARE_SAVE_SUCCESS' : 'COM_GETADDSHARE_SAVE_FAILED'))
      reply(ok)
    } catch {
      notify('error', Joomla.Text._('COM_GETADDSHARE_SAVE_FAILED'))
      reply(false)
    }
  })
})()
