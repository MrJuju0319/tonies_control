;(() => {
  const cards = new WeakMap()
  const revisions = new WeakMap()
  const clean = value => value === null || value === undefined ? '' : String(value).trim()
  const yes = value => ['1', 'true', 'on', 'yes'].includes(clean(value).toLowerCase())
  const pad = value => String(value).padStart(2, '0')

  function stateOf(values) {
    const received = clean(values.received).toLowerCase()
    const rawOnline = clean(values.onlineState).toLowerCase()
    const announcedOffline = ['offline', 'disconnected'].includes(rawOnline)
    const collected = clean(values.collected)
    const stampMatch = collected.match(/^(\d{4})-(\d{2})-(\d{2})[ T](\d{2}):(\d{2})(?::(\d{2}))?/)
    const collectedTs = stampMatch ? new Date(Number(stampMatch[1]), Number(stampMatch[2]) - 1, Number(stampMatch[3]), Number(stampMatch[4]), Number(stampMatch[5]), Number(stampMatch[6] || 0)).getTime() : null
    const expired = collectedTs !== null && Number.isFinite(collectedTs) && Date.now() - collectedTs > 12 * 60 * 1000
    const stale = !announcedOffline && (['0', 'false', 'off'].includes(received) || expired)
    const online = !stale && ['connected', 'online'].includes(rawOnline)
    const offline = !stale && announcedOffline
    const unknown = !online && !offline && !stale
    const figure = clean(values.figure)
    const present = figure !== '' && figure !== '—'
    const pausedRaw = clean(values.paused).toLowerCase()
    const paused = yes(values.paused)
    const ended = yes(values.ended)
    const resume = ended || paused
    const active = online && present && !resume && ['0', 'false', 'off'].includes(pausedRaw)
    return { stale, online, offline, unknown, present, paused, ended, resume, active }
  }

  function numberOrNull(value, min, max) {
    const text = clean(value)
    if (text === '' || !Number.isFinite(Number(text))) return null
    const number = Math.round(Number(text))
    return Math.max(min, Math.min(max, number))
  }

  function splitTitle(raw) {
    const text = clean(raw)
    if (!text || text === 'Inconnue') return { brand: '', title: 'Figurine inconnue' }
    const parts = text.split(/\s+—\s+/)
    if (parts.length > 1) return { brand: parts[0], title: parts.slice(1).join(' — ') }
    return { brand: '', title: text }
  }

  function remainingText(state, values) {
    if (!state.present) return '—'
    if (state.ended) return '-0:00'
    if (!state.online || !state.active) return '—'
    const until = Number(clean(values.chapterUntilMs))
    if (!Number.isFinite(until) || until <= 0) return '—'
    const seconds = Math.max(0, Math.round((until - Date.now()) / 1000))
    return '-' + Math.floor(seconds / 60) + ':' + pad(seconds % 60)
  }

  function mount(root, data) {
    const q = selector => root.querySelector(selector)
    const values = Object.assign({}, data.values || {})
    const ids = data.ids || {}
    const conn = q('.tc-connline')
    const connText = q('.tc-conn-text')
    const batt = q('.tc-batt')
    const battLevel = q('.tc-batt-level')
    const battText = q('.tc-batt-text')
    const battSub = q('.tc-batt-sub')
    const playState = q('.tc-playstate')
    const figureImg = q('.tc-figure-img')
    const figurePh = q('.tc-figure-ph')
    const coverImg = q('.tc-cover-img')
    const coverPh = q('.tc-cover-ph')
    const eyebrow = q('.tc-eyebrow')
    const storyTitle = q('.tc-storytitle')
    const chapterEl = q('.tc-chapter')
    const posEl = q('.tc-pos')
    const remainEl = q('.tc-remain')
    const transport = q('.tc-transport')
    const play = q('.tc-play')
    const iconPlay = q('.tc-icon-play')
    const iconPause = q('.tc-icon-pause')
    const restart = q('.tc-restart')
    const prev = q('.tc-prev')
    const next = q('.tc-next')
    const sleep = q('.tc-sleep')
    const volume = q('.tc-volume')
    const slider = q('.tc-range')
    const mute = q('.tc-mute')
    const iconVol = q('.tc-icon-vol')
    const iconMute = q('.tc-icon-mute')
    const segs = Array.from(root.querySelectorAll('.tc-seg'))
    const timeEl = q('.tc-time')
    let busy = false
    let adjusting = false
    let pendingLevel = null
    let lastLevel = numberOrNull(values.level, 0, 13) || 0
    let lastStale = false

    const setHidden = (el, hide) => { if (el) el.toggleAttribute('hidden', !!hide) }

    function paintSegments(level) {
      const value = level === null ? 0 : Math.max(0, Math.min(13, Math.round(level)))
      segs.forEach((seg, index) => seg.classList.toggle('on', index < value))
      slider.title = 'Volume ' + value + ' / 13'
      slider.setAttribute('aria-valuetext', slider.title)
    }

    function render() {
      const state = stateOf(values)
      const { stale, online, offline, present, paused, ended, resume, active } = state
      const connection = online ? 'online' : stale ? 'stale' : offline ? 'offline' : 'unknown'
      const connectionLabel = online ? 'Connectée' : stale ? 'Données indisponibles' : offline ? 'Hors ligne' : 'Connexion inconnue'
      lastStale = stale
      conn.dataset.state = connection
      connText.textContent = connectionLabel
      for (const name of ['online', 'offline', 'stale', 'unknown']) root.classList.toggle('tc-conn-' + name, connection === name)

      const percent = numberOrNull(values.percent, 0, 100)
      battText.textContent = percent === null ? '—' : percent + ' %'
      const status = clean(values.status).toLowerCase()
      battSub.textContent = percent === null ? '' : status === 'full' ? 'Chargée' : status === 'charging' ? 'En charge' : ''
      battLevel.setAttribute('width', String(Math.round(14 * (percent === null ? 0 : percent) / 100 * 10) / 10))
      batt.classList.toggle('is-low', percent !== null && percent <= 20)
      batt.classList.toggle('is-critical', percent !== null && percent <= 10)
      batt.classList.toggle('is-charging', status === 'charging')

      const { brand, title } = present ? splitTitle(values.figureTitle) : { brand: '', title: 'Aucune figurine' }
      eyebrow.textContent = present ? brand : ''
      setHidden(eyebrow, !present || !brand)
      storyTitle.textContent = title
      figureImg.alt = title
      const chapter = numberOrNull(values.chapter, 0, 100000)
      const total = numberOrNull(values.figureTracks, 0, 1000) || 0
      const chapterTitle = clean(values.chapterTitle)
      chapterEl.textContent = !present ? 'Aucune histoire' : chapterTitle || (chapter !== null ? 'Chapitre ' + (chapter + 1) : 'Histoire')
      posEl.textContent = chapter === null ? '—' : total > 0 ? (chapter + 1) + '/' + total : 'Ch.' + (chapter + 1)
      remainEl.textContent = remainingText(state, values)

      let playStateText = ''
      if (present && online) playStateText = ended ? 'Terminée' : paused ? 'En pause' : active ? 'Lecture' : 'À l’arrêt'
      playState.textContent = playStateText
      setHidden(playState, !playStateText)
      playState.classList.toggle('is-idle', playStateText === 'À l’arrêt' || playStateText === 'Terminée')
      playState.classList.toggle('is-ended', playStateText === 'Terminée')

      const figureUrl = clean(values.figureImage)
      if (/^https:\/\//.test(figureUrl)) {
        if (figureImg.getAttribute('src') !== figureUrl) figureImg.src = figureUrl
        setHidden(figureImg, false)
        setHidden(figurePh, true)
      } else {
        setHidden(figureImg, true)
        setHidden(figurePh, false)
        figureImg.removeAttribute('src')
      }
      const coverUrl = clean(values.figureCover)
      if (/^https:\/\//.test(coverUrl)) {
        if (coverImg.getAttribute('src') !== coverUrl) coverImg.src = coverUrl
        setHidden(coverImg, false)
        setHidden(coverPh, true)
      } else {
        setHidden(coverImg, true)
        setHidden(coverPh, false)
        coverImg.removeAttribute('src')
      }

      const playId = active ? ids.do_pause : ids.do_start
      setHidden(play, !playId)
      play.disabled = busy || !online || !present || !(active || resume)
      const playTitle = active ? 'Mettre en pause' : ended ? 'Relancer la lecture' : paused ? 'Reprendre la lecture' : 'Lancer la lecture'
      play.title = playTitle
      play.setAttribute('aria-label', playTitle)
      setHidden(iconPlay, active)
      setHidden(iconPause, !active)

      setHidden(restart, !ids.do_restart)
      restart.disabled = busy || !online || !present
      setHidden(prev, !ids.do_previous)
      prev.disabled = busy || !online || !present || chapter === null || chapter < 1
      setHidden(next, !ids.do_next)
      next.disabled = busy || !online || !present || chapter === null || (total > 0 && chapter + 1 >= total)
      setHidden(sleep, !ids.do_sleep)
      sleep.disabled = busy || !online
      setHidden(transport, !(playId || ids.do_restart || ids.do_previous || ids.do_next || ids.do_sleep))

      setHidden(volume, !ids.do_level)
      const level = pendingLevel !== null ? pendingLevel : numberOrNull(values.level, 0, 13)
      if (level !== null && level > 0) lastLevel = level
      const showLevel = level === null ? 0 : level
      if (!adjusting) {
        slider.value = String(showLevel)
        paintSegments(level)
      }
      slider.disabled = busy || !online || !ids.do_level || !present
      slider.title = 'Volume ' + showLevel + ' / 13'
      slider.setAttribute('aria-valuetext', slider.title)
      mute.disabled = busy || !online || !ids.do_level || !present
      mute.title = showLevel === 0 ? 'Rétablir le son' : 'Couper le son'
      mute.setAttribute('aria-label', mute.title)
      setHidden(iconVol, showLevel === 0)
      setHidden(iconMute, showLevel !== 0)

      const collected = clean(values.collected)
      const stamp = collected.match(/^\d{4}-\d{2}-\d{2}[ T](\d{2}:\d{2})/)
      timeEl.textContent = stamp ? (stale ? 'Dernière tentative ' : 'Mise à jour ') + stamp[1] : ''
      timeEl.title = collected
    }

    function send(id, payload = {}, after) {
      if (!id || busy) return
      busy = true
      render()
      let finished = false
      const done = () => {
        if (finished) return
        finished = true
        busy = false
        render()
        if (after) after()
      }
      const timer = setTimeout(done, 65000)
      const once = () => { clearTimeout(timer); done() }
      try {
        jeedom.cmd.execute({ id, value: payload, success: once, error: error => {
          once()
          if (window.jeedomUtils && window.jeedomUtils.showAlert) {
            jeedomUtils.showAlert({ message: 'Commande non envoyée : ' + ((error && error.message) || 'réessayer'), level: 'danger' })
          }
        }})
      } catch (error) {
        once()
        throw error
      }
    }

    play.addEventListener('click', () => {
      const state = stateOf(values)
      const id = state.active ? ids.do_pause : ids.do_start
      if (id) send(id)
    })
    restart.addEventListener('click', () => send(ids.do_restart))
    prev.addEventListener('click', () => send(ids.do_previous))
    next.addEventListener('click', () => send(ids.do_next))
    sleep.addEventListener('click', () => send(ids.do_sleep))
    slider.addEventListener('input', () => {
      adjusting = true
      const level = numberOrNull(slider.value, 0, 13)
      paintSegments(level)
    })
    slider.addEventListener('change', () => {
      adjusting = false
      const level = numberOrNull(slider.value, 0, 13)
      if (level === null || slider.disabled || busy) { render(); return }
      pendingLevel = level
      send(ids.do_level, { slider: level })
      setTimeout(() => { if (pendingLevel === level) { pendingLevel = null; render() } }, 5000)
    })
    mute.addEventListener('click', () => {
      const current = numberOrNull(values.level, 0, 13) || 0
      const target = current === 0 ? (lastLevel > 0 ? lastLevel : 6) : 0
      pendingLevel = target
      send(ids.do_level, { slider: target })
      setTimeout(() => { if (pendingLevel === target) { pendingLevel = null; render() } }, 5000)
    })

    cards.set(root, { ids, values, render, tick: () => { const state = stateOf(values); if (state.stale !== lastStale) render(); else remainEl.textContent = remainingText(state, values) }, clearPending: key => { if (key === 'level') pendingLevel = null } })
    render()
  }

  // Jeedom vide cmd.update lors des navigations AJAX. Écouter aussi le bus
  // natif en capture, sans republier les valeurs initiales aux autres widgets.
  function update(id, options) {
    const value = options?.value ?? options?.display_value
    if (value === undefined) return
    document.querySelectorAll('.tc-card[data-tc]').forEach(root => {
      const card = cards.get(root)
      if (!card) return
      const key = Object.keys(card.ids).find(k => String(card.ids[k]) === String(id))
      if (!key || !(key in card.values)) return
      revisions.set(root, (revisions.get(root) || 0) + 1)
      if (card.values[key] === value) return
      card.values[key] = value
      card.clearPending(key)
      card.render()
    })
  }
  document.addEventListener('cmd::update', e => {
    for (const item of Object.values(e.detail || {})) {
      if (item?.cmd_id) update(item.cmd_id, item)
    }
  }, true)

  window.toniesControlInit = () => {
    document.querySelectorAll('.tc-card[data-tc]').forEach(root => {
      if (!cards.has(root)) {
        let data
        try { data = JSON.parse(decodeURIComponent(root.dataset.tc)) } catch (error) { return }
        mount(root, data)
      }
      const card = cards.get(root)
      if (!card || !window.jeedom?.cmd?.addUpdateFunction) return
      // addUpdateFunction déduplique les callbacks pour chaque identifiant.
      for (const key of Object.keys(card.values)) {
        const id = card.ids[key]
        if (id) jeedom.cmd.addUpdateFunction(id, options => update(id, options))
      }
    })
  }

  // Rattrapage groupé depuis le cache Jeedom uniquement. Un événement plus
  // récent reste prioritaire sur toute réponse HTTP démarrée avant lui.
  let pending = false
  async function reconcile() {
    if (pending || document.hidden) return
    window.toniesControlInit()
    const targets = Array.from(document.querySelectorAll('.tc-card[data-tc]'))
      .filter(root => root.getClientRects().length && cards.has(root))
      .map(root => ({ root, id: root.getAttribute('data-eqLogic_id'), revision: revisions.get(root) }))
    if (!targets.length) return
    pending = true
    const controller = new AbortController()
    const timeout = setTimeout(() => controller.abort(), 6500)
    try {
      const body = new URLSearchParams({action: 'widgetStates', ids: [...new Set(targets.map(t => t.id))].join(',')})
      const response = await fetch('plugins/tonies_control/core/ajax/tonies_control.ajax.php', {
        method: 'POST', credentials: 'same-origin', cache: 'no-store', body,
        headers: {'X-Requested-With': 'XMLHttpRequest'}, signal: controller.signal
      })
      if (!response.ok) return
      const data = await response.json()
      if (data.state !== 'ok') return
      for (const {root, id, revision} of targets) {
        const values = data.result?.[id]
        if (!values || !root.isConnected || revisions.get(root) !== revision) continue
        const card = cards.get(root)
        let changed = false
        for (const key of Object.keys(card.values)) {
          if (Object.hasOwn(values, key) && values[key] !== card.values[key]) {
            card.values[key] = values[key]
            changed = true
          }
        }
        if (changed) card.render()
      }
    } catch (_) { /* Conserver les états et leur date en cas de perte réseau. */ }
    finally { clearTimeout(timeout); pending = false }
  }
  window.addEventListener('online', reconcile)
  document.addEventListener('visibilitychange', reconcile)
  setInterval(reconcile, 10000)
  window.toniesControlInit()
  setInterval(() => {
    document.querySelectorAll('.tc-card[data-tc]').forEach(root => {
      const card = cards.get(root)
      if (card) card.tick()
    })
  }, 1000)
})()