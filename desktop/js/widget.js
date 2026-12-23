;(() => {
  const cards = new WeakMap()
  const registered = new Set()
  const clean = value => String(value ?? '').trim()
  const number = (value, max) => {
    const n = Number(clean(value))
    return clean(value) && Number.isInteger(n) && n >= 0 && n <= max ? n : null
  }
  const yes = value => ['1', 'true', 'on'].includes(clean(value))

  function mount(root, {name, ids, values}) {
    const find = selector => root.querySelector(selector)
    const play = find('.tc-play')
    const sleep = find('.tc-sleep')
    const slider = find('input')
    const controls = find('.tc-controls')
    const title = find('.tc-title')
    const link = find('.tc-link')
    const power = find('.tc-power')
    const time = find('.tc-time')
    const v = values
  const powerText = power.querySelector('span')
  const powerBolt = power.querySelector('i')
    let action, busy = false, adjusting = false
    find('.tc-name').textContent = find('.tc-name').title = clean(name)
    sleep.hidden = !ids.do_sleep

    function render() {
      const stale = ['0','false','off'].includes(clean(v.received).toLowerCase())
      const online = !stale && ['connected','online'].includes(v.onlineState)
      const offline = !stale && ['offline','disconnected'].includes(v.onlineState)
      link.dataset.state = online ? 'online' : stale ? 'stale' : offline ? 'offline' : 'unknown'
      link.textContent = online ? 'En ligne' : stale ? 'Données indisponibles' : offline ? 'Hors ligne' : 'Connexion inconnue'
      const pct = number(v.percent, 100)
      powerText.textContent = pct === null ? '—' : pct + ' %'
      power.style.setProperty('--charge', (pct ?? 0) + '%')
      power.classList.toggle('is-low', pct !== null && pct <= 20)
      power.classList.toggle('is-critical', pct !== null && pct <= 10)
      powerBolt.hidden = v.status !== 'charging'
      power.title = v.status === 'charging' ? 'Batterie en charge' : 'Batterie'
      for (const [name, on] of [['online', online], ['offline', offline], ['stale', stale], ['unknown', !online && !offline && !stale]]) root.classList.toggle('tc-conn-' + name, on)

      const present = !!clean(v.figure) && clean(v.figure) !== '—'
      const story = clean(v.figureTitle)
      const known = story && story !== 'Inconnue'
      const ended = yes(v.ended)
      const resume = ended || yes(v.paused)
      const active = online && present && !resume && ['0','false','off'].includes(clean(v.paused))
      title.textContent = title.title = !present ? 'Aucune figurine' : known ? story : 'Figurine inconnue'
      find('.tc-label').textContent = stale ? 'DONNÉES INDISPONIBLES' : online ? (active ? 'EN COURS' : 'À L’ARRÊT') : 'HORS LIGNE'
      const details = [(stale || !online) ? (present ? 'Dernière lecture connue' : stale ? 'En attente de données' : 'En attente de connexion') : !present ? 'Pose une figurine sur la Toniebox' : ended ? 'Terminée'
        : yes(v.paused) ? 'En pause' : active ? 'Lecture' : 'État inconnu']
      const chapter = number(v.chapter, Number.MAX_SAFE_INTEGER - 1)
      if (online && present && chapter !== null) details.push('Chapitre ' + (chapter + 1))
      if (online && present && yes(v.timer)) details.push('Minuterie active')
      find('.tc-state').textContent = details.filter(Boolean).join(' · ')
      const stamp = clean(v.collected).match(/(?:^|[ T])([01]\d|2[0-3]):([0-5]\d)\b/)
      time.textContent = stamp ? (stale ? 'Dernière tentative ' : 'Mis à jour ') + stamp[1] + ':' + stamp[2] : ''
      time.title = clean(v.collected)

      action = active ? ids.do_pause : ids.do_start
      play.hidden = !action
      play.disabled = busy || !online || !present || !(active || resume)
      play.title = active ? 'Mettre en pause' : ended ? 'Relancer la lecture' : 'Reprendre la lecture'
      play.setAttribute('aria-label', play.title)
      play.firstElementChild.className = active ? 'fas fa-pause' : 'fas fa-play'
      sleep.disabled = busy || !online
      const level = number(v.level, 13)
      controls.hidden = !action && !ids.do_sleep && !ids.do_level
      slider.disabled = busy || !online || !ids.do_level || !present
      if (!adjusting || slider.disabled) slider.value = level ?? 0
      find('.tc-level').textContent = level === null ? '—' : level + '/13'
      slider.title = 'Volume ' + (level ?? 'inconnu') + ' / 13'
      slider.setAttribute('aria-valuetext', slider.title)
      controls.setAttribute('aria-busy', String(busy))
    }

    function send(id, value = {}) {
      if (!id || busy) return
      busy = true
      render()
      const done = () => {
        busy = false
        render()
      }
      try {
        let finished = false
        const once = () => { if (!finished) { finished = true; done() } }
        setTimeout(once, 55000)
        jeedom.cmd.execute({id, value, success: once, error: err => {
          once()
          if (window.jeedomUtils?.showAlert) jeedomUtils.showAlert({message: 'Commande non envoyée : ' + (err?.message || 'réessayer'), level: 'danger'})
        }})
      } catch (error) {
        done()
        throw error
      }
    }
    play.addEventListener('click', () => send(action))
    sleep.addEventListener('click', () => send(ids.do_sleep))
    slider.addEventListener('input', () => { adjusting = true })
    slider.addEventListener('change', () => {
      adjusting = false
      const level = number(slider.value, 13)
      if (level !== null && !slider.disabled) send(ids.do_level, {slider: level})
    })
    cards.set(root, {ids, values, render})
    render()
  }

  function update(id, options) {
    document.querySelectorAll('.tc-card[data-tc]').forEach(root => {
      const card = cards.get(root)
      if (!card) return
      const key = Object.keys(card.ids).find(k => card.ids[k] === id)
      if (!key) return
      card.values[key] = options?.value ?? options?.display_value ?? ''
      card.render()
    })
  }

  window.toniesControlInit = () => {
    const initial = []
    document.querySelectorAll('.tc-card[data-tc]').forEach(root => {
      if (cards.has(root)) return
      const data = JSON.parse(decodeURIComponent(root.dataset.tc))
      mount(root, data)
      for (const [key, value] of Object.entries(data.values)) {
        const id = data.ids[key]
        if (!id || registered.has(id)) continue
        jeedom.cmd.addUpdateFunction(id, options => update(id, options))
        registered.add(id)
        initial.push({cmd_id: id, value, display_value: value})
      }
    })
    if (initial.length) jeedom.cmd.refreshValue(initial)
  }
  window.toniesControlInit()
})()