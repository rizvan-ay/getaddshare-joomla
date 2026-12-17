(() => {
  const frames = Array.from(document.querySelectorAll('iframe[data-getaddshare-widget="1"]'))
  const mobileQuery = window.matchMedia('(max-width: 639px)')
  const coarseQuery = window.matchMedia('(pointer: coarse)')
  const isMobile = () => mobileQuery.matches || coarseQuery.matches || window.screen.width <= 639

  function pageContext(frame, origin) {
    frame.contentWindow?.postMessage({
      type: 'addthis:page-context',
      title: document.querySelector('meta[property="og:title"]')?.getAttribute('content') || document.title,
      description: document.querySelector('meta[name="description"]')?.getAttribute('content') || document.querySelector('meta[property="og:description"]')?.getAttribute('content') || '',
      url: window.location.href,
    }, origin)
  }

  function postViewport(frame, origin) {
    frame.contentWindow?.postMessage({ type: 'addthis:viewport', viewport: isMobile() ? 'mobile' : 'desktop' }, origin)
  }

  function sendContactRequest(frame, origin, message) {
    if (!message || !['captcha', 'submit'].includes(message.kind) || typeof message.id !== 'string') return
    const endpoint = frame.closest('[data-getaddshare-contact-endpoint]')?.getAttribute('data-getaddshare-contact-endpoint')
    if (!endpoint) return

    const body = new FormData()
    body.append('getaddshare[kind]', message.kind)
    if (Array.isArray(message.entries)) {
      for (const entry of message.entries.slice(0, 100)) {
        if (!Array.isArray(entry) || typeof entry[0] !== 'string') continue
        const key = entry[0]
        if (!/^[A-Za-z0-9_]+(?:\[\])?$/.test(key)) continue
        const value = entry[1]
        if (typeof value === 'string') body.append(`getaddshare[fields][${key}]`, value.slice(0, 20000))
        else if (value instanceof File && value.size <= 5 * 1024 * 1024) body.append(`getaddshare[uploads][${key.replace(/\[\]$/, '')}]`, value, value.name)
      }
    }

    fetch(endpoint, { method: 'POST', credentials: 'same-origin', cache: 'no-store', body })
      .then(async (response) => ({ response, json: await response.json().catch(() => null) }))
      .then(({ response, json }) => {
        frame.contentWindow?.postMessage({
          type: 'addthis:contact-response',
          id: message.id,
          ok: response.ok && json?.ok === true,
          status: response.status,
          json,
        }, origin)
      })
      .catch(() => {
        frame.contentWindow?.postMessage({ type: 'addthis:contact-response', id: message.id, ok: false, status: 0, json: null }, origin)
      })
  }

  frames.forEach((frame) => {
    const url = new URL(frame.src, window.location.href)
    const origin = url.origin
    const mode = url.searchParams.get('mode')
    const size = url.searchParams.get('size')
    const buttonSize = size === 'small' ? 32 : size === 'large' ? 48 : 40
    const heightValue = Number(url.searchParams.get('height'))
    const height = Number.isFinite(heightValue) && heightValue > 0 ? Math.min(heightValue, 2000) : 96
    const collapsedWidth = `${buttonSize + 16}px`
    const expandedWidth = '224px'
    const showLabels = url.searchParams.get('labels') !== 'false'
    let dockExpanded = false
    let mobileDockExpanded = false
    let mobileDockHeight = 76
    let moreOpen = false
    let contactOpen = false

    const applyContact = () => {
      const mobile = isMobile() || window.screen.width <= 639
      const position = url.searchParams.get(mobile ? 'mobile-position' : 'desktop-position')
      const scale = mobile && !document.querySelector('meta[name="viewport" i]') && window.screen.width <= 639
        ? Math.max(1, window.innerWidth / window.screen.width) : 1
      let showBubble = true
      try {
        showBubble = JSON.parse(url.searchParams.get('contact') || '{}').bb !== 0
      } catch {
        showBubble = true
      }
      Object.assign(frame.style, {
        position: 'fixed', zIndex: '2147483000', display: 'block', border: '0', margin: '0', overflow: 'hidden',
        background: 'transparent', colorScheme: 'normal', transform: 'none', maxWidth: 'none', maxHeight: 'none',
        top: 'auto', right: 'auto', bottom: 'auto', left: 'auto', width: contactOpen ? '100%' : showBubble ? (mobile ? 'min(320px,calc(100vw - 24px))' : 'min(300px,calc(100vw - 24px))') : '72px',
        height: contactOpen ? '100%' : '72px',
      })
      if (contactOpen) {
        frame.style.top = '0'
        frame.style.left = '0'
      } else {
        frame.style.bottom = 'calc(12px + env(safe-area-inset-bottom, 0px))'
        frame.style[position === 'bottom-left' ? 'left' : 'right'] = '12px'
      }
      frame.style.transformOrigin = ''
      if (scale > 1) {
        frame.style.transform = `scale(${scale})`
        frame.style.transformOrigin = contactOpen ? 'top left' : position === 'bottom-left' ? 'bottom left' : 'bottom right'
        if (contactOpen) {
          frame.style.width = `${window.innerWidth / scale}px`
          frame.style.height = `${window.innerHeight / scale}px`
        } else {
          if (showBubble) frame.style.width = `${Math.min(320, window.screen.width - 24)}px`
          frame.style.bottom = `calc(${12 * scale}px + env(safe-area-inset-bottom, 0px))`
          frame.style[position === 'bottom-left' ? 'left' : 'right'] = `${12 * scale}px`
        }
      }
      frame.contentWindow?.postMessage({ type: 'addthis:viewport', viewport: mobile ? 'mobile' : 'desktop' }, origin)
    }

    const applyDock = () => {
      const mobile = isMobile()
      const scale = mobile && !document.querySelector('meta[name="viewport" i]') && window.screen.width <= 639
        ? Math.max(1, window.innerWidth / window.screen.width) : 1
      const requested = url.searchParams.get(mobile ? 'mobile-position' : 'desktop-position')
      const position = mobile
        ? mobileDockExpanded && ['bottom-left', 'bottom-center', 'bottom-right'].includes(requested) ? requested : 'bottom-left'
        : ['left-center', 'right-center', 'bottom-left', 'bottom-center', 'bottom-right'].includes(requested) ? requested : 'right-center'
      const side = !mobile && ['left-center', 'right-center'].includes(position)
      if (!side) dockExpanded = false
      if (!mobile) mobileDockExpanded = false
      const mobileWidth = Math.max(0, window.innerWidth / scale - 16)
      Object.assign(frame.style, {
        position: 'fixed', zIndex: '2147483000', display: 'block', boxSizing: 'border-box', border: '0', overflow: 'hidden', margin: '0',
        transition: 'width 180ms ease, height 180ms ease',
        width: mobile ? `${mobileWidth}px` : side ? (dockExpanded ? expandedWidth : collapsedWidth) : 'min(560px,calc(100vw - 40px))',
        height: mobile ? `${mobileDockExpanded ? mobileDockHeight : 76}px` : side ? `${height}px` : `${buttonSize + 16}px`,
        maxWidth: mobile ? `${mobileWidth}px` : 'calc(100vw - 24px)',
        maxHeight: mobile ? `${Math.max(0, window.innerHeight / scale - 24)}px` : 'calc(100dvh - 24px)',
        top: 'auto', right: 'auto', bottom: 'auto', left: 'auto', transform: 'none', transformOrigin: '',
      })
      frame.dataset.addthisSideDock = String(side)
      frame.dataset.addthisLabels = String(showLabels)
      frame.dataset.addthisMobile = String(mobile)
      frame.dataset.addthisCollapsedWidth = collapsedWidth
      frame.dataset.addthisExpandedWidth = expandedWidth
      const peers = frames.filter((other) => {
        const otherUrl = new URL(other.src, window.location.href)
        if (otherUrl.searchParams.get('mode') === 'contact') return false
        const requestedPosition = otherUrl.searchParams.get(mobile ? 'mobile-position' : 'desktop-position')
        const otherPosition = mobile ? 'bottom-left' : ['left-center', 'right-center', 'bottom-left', 'bottom-center', 'bottom-right'].includes(requestedPosition) ? requestedPosition : 'right-center'
        return other === frame || otherPosition === position
      })
      if (side) {
        const maxPeerHeight = Math.max(40, Math.floor((window.innerHeight - 24 - (peers.length - 1) * 12) / peers.length))
        const heights = peers.map((other) => {
          const value = Number(new URL(other.src, window.location.href).searchParams.get('height'))
          return Math.min(maxPeerHeight, Number.isFinite(value) && value > 0 ? Math.min(value, 2000) : 96)
        })
        const index = peers.indexOf(frame)
        const total = heights.reduce((sum, value) => sum + value, 0) + (peers.length - 1) * 12
        const offset = heights.slice(0, index).reduce((sum, value) => sum + value + 12, 0) + heights[index] / 2 - total / 2
        frame.style.maxHeight = `${maxPeerHeight}px`
        frame.style[position === 'left-center' ? 'left' : 'right'] = '20px'
        frame.style.top = `calc(50% + ${offset}px)`
        frame.style.transform = 'translateY(-50%)'
      } else {
        const contactAtPosition = frames.some((other) => {
          const otherUrl = new URL(other.src, window.location.href)
          if (otherUrl.searchParams.get('mode') !== 'contact') return false
          const contactPosition = otherUrl.searchParams.get(mobile ? 'mobile-position' : 'desktop-position') === 'bottom-left' ? 'bottom-left' : 'bottom-right'
          return mobile || contactPosition === position
        })
        const offset = (contactAtPosition ? 80 : 0) + peers.indexOf(frame) * (mobile ? 80 : buttonSize + 28)
        frame.style.bottom = mobile ? `calc(${(8 + offset) * scale}px + env(safe-area-inset-bottom, 0px))` : `${20 + offset}px`
        if (position === 'bottom-left') frame.style.left = mobile ? `${8 * scale}px` : '20px'
        else if (position === 'bottom-right') frame.style.right = mobile ? `${8 * scale}px` : '20px'
        else { frame.style.left = '50%'; frame.style.transform = 'translateX(-50%)' }
        if (mobile && scale > 1) {
          frame.style.transform = position === 'bottom-center' ? `translateX(-50%) scale(${scale})` : `scale(${scale})`
          frame.style.transformOrigin = position === 'bottom-center' ? 'bottom center' : position === 'bottom-right' ? 'bottom right' : 'bottom left'
        }
      }
      if (moreOpen) {
        frame.style.transition = 'none'; frame.style.top = '0'; frame.style.left = '0'; frame.style.right = 'auto'
        frame.style.bottom = 'auto'; frame.style.width = '100%'; frame.style.height = '100%'; frame.style.maxWidth = 'none'
        frame.style.maxHeight = 'none'; frame.style.transform = 'none'
      }
      postViewport(frame, origin)
    }

    const apply = mode === 'contact' ? applyContact : applyDock
    frame.addEventListener('load', () => { pageContext(frame, origin); apply() })
    window.addEventListener('message', (event) => {
      if (event.source !== frame.contentWindow || event.origin !== origin) return
      const message = event.data
      if (!message || typeof message !== 'object') return
      if (message.type === 'addthis:request-context') { pageContext(frame, origin); return }
      if (message.type === 'addthis:request-viewport') { apply(); return }
      if (mode === 'contact') {
        if (message.type === 'addthis:contact-open') { contactOpen = message.open === true; applyContact() }
        if (message.type === 'addthis:contact-request') sendContactRequest(frame, origin, message)
        return
      }
      if (message.type === 'addthis:dock-height') {
        if (mobileDockExpanded && !moreOpen && typeof message.height === 'number' && Number.isFinite(message.height)) {
          const nextHeight = Math.max(76, Math.min(2000, Math.ceil(message.height)))
          if (nextHeight !== mobileDockHeight) { mobileDockHeight = nextHeight; applyDock() }
        }
        return
      }
      if (message.type === 'addthis:more-open') {
        const opening = message.open === true
        const rect = opening && !moreOpen ? frame.getBoundingClientRect() : null
        moreOpen = opening
        applyDock()
        if (rect) frame.contentWindow?.postMessage({ type: 'addthis:more-frame', rect: { left: rect.left, top: rect.top, width: rect.width, height: rect.height } }, origin)
      } else if (message.type === 'addthis:dock-expand') {
        if (message.mobile === true) {
          if (frame.dataset.addthisMobile === 'true') { mobileDockExpanded = message.expanded === true; applyDock() }
        } else if (frame.dataset.addthisSideDock === 'true' && frame.dataset.addthisLabels === 'true') {
          dockExpanded = message.expanded === true
          frame.style.width = dockExpanded ? expandedWidth : collapsedWidth
        }
      }
    })

    if (mode === 'contact') {
      mobileQuery.addEventListener('change', applyContact)
      coarseQuery.addEventListener('change', applyContact)
      window.addEventListener('resize', applyContact)
    } else {
      mobileQuery.addEventListener('change', applyDock)
      coarseQuery.addEventListener('change', applyDock)
      window.addEventListener('resize', applyDock)
    }
    pageContext(frame, origin)
    apply()
  })

  window.addEventListener('resize', () => frames.forEach((frame) => {
    postViewport(frame, new URL(frame.src, window.location.href).origin)
  }))
  window.addEventListener('popstate', () => frames.forEach((frame) => pageContext(frame, new URL(frame.src, window.location.href).origin)))
  window.addEventListener('hashchange', () => frames.forEach((frame) => pageContext(frame, new URL(frame.src, window.location.href).origin)))
})()
