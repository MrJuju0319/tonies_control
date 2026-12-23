// Le cœur Jeedom gère les cartes, les onglets, les valeurs et la sauvegarde.
(() => {
  const root = document.getElementById('tcAdmin')
  const detail = root.querySelector('.eqLogic')
  detail.hidden = false
  detail.unseen()
  root.addEventListener('keydown', event => {
    if (event.target.matches('[role="button"]') && ['Enter', ' '].includes(event.key)) {
      event.preventDefault()
      if (!event.repeat) event.target.click()
    }
  })
  const sync = document.getElementById('bt_tcSync')
  if (sync) sync.addEventListener('click', () => {
    if (sync.dataset.busy === '1') return
    sync.dataset.busy = '1'
    const icon = sync.querySelector('i')
    if (icon) icon.classList.add('fa-spin')
    const done = () => { sync.dataset.busy = '0'; if (icon) icon.classList.remove('fa-spin') }
    const notify = (message, level) => { if (window.jeedomUtils && jeedomUtils.showAlert) jeedomUtils.showAlert({message, level}) }
    $.ajax({
      type: 'POST',
      url: 'plugins/tonies_control/core/ajax/tonies_control.ajax.php',
      data: {action: 'sync'},
      dataType: 'json',
      success: data => {
        done()
        if (data.state !== 'ok') { notify(data.result || 'Synchronisation impossible', 'danger'); return }
        notify('Synchronisation terminée : ' + ((data.result && data.result.count) || 0) + ' équipements', 'success')
        setTimeout(() => location.reload(), 700)
      },
      error: xhr => {
        done()
        const message = (xhr.responseJSON && (xhr.responseJSON.result || xhr.responseJSON.message)) || xhr.statusText || 'Synchronisation impossible'
        notify(message, 'danger')
      }
    })
  })
})()

function printEqLogic(data) {
  const list = document.getElementById('tcReadings')
  list.replaceChildren()
  const card = document.querySelector('#tcAdmin .eqLogicDisplayCard.active img')
  if (card) document.getElementById('img_device').src = card.src
  const box = data.configuration?.kind === 'box'
  const labels = box ? {
    onlineState: '{{Connexion}}', figureTitle: '{{Histoire}}', percent: '{{Batterie}}', hardwarePercentage: '{{Volume}}',
    firmwareVersion: '{{Micrologiciel}}', received: '{{Réception MQTT}}'
  } : { chaptersPresent: '{{Chapitres}}', secondsPresent: '{{Durée}}', secondsRemaining: '{{Temps libre}}' }
  labels.collected = '{{Dernière collecte}}'
  const cmds = new Map(Object.values(data.cmd || {}).map(c => [c.logicalId, c]))
  for (const [key, label] of Object.entries(labels)) {
    const c = cmds.get(key)
    const value = c?.state
    let text = '—'
    if (value !== undefined && value !== null && value !== '') {
      if (key === 'received') text = Number(value) ? '{{Oui}}' : '{{Non}}'
      else if (value === 'connected') text = '{{Connectée}}'
      else if (value === 'disconnected') text = '{{Déconnectée}}'
      else text = String(value) + (c.unite ? ' ' + c.unite : '')
    }
    const dt = document.createElement('dt')
    const dd = document.createElement('dd')
    dt.textContent = label
    dd.textContent = text
    list.append(dt, dd)
  }
}

function addCmdToTable(cmd) {
  const row = document.createElement('tr')
  row.className = 'cmd'
  row.dataset.cmd_id = Number(cmd.id)
  const info = cmd.type === 'info'
  const historic = info ? `<label><input type="checkbox" class="cmdAttr" data-l1key="isHistorized"> {{Historiser}}</label>` : ''
  row.innerHTML = `<td><span class="cmdAttr" data-l1key="id"></span></td>
    <td><input class="cmdAttr form-control input-sm" aria-label="{{Nom de la commande}}" data-l1key="name"></td>
    <td><span class="label label-default"></span></td>
    <td><label><input type="checkbox" class="cmdAttr" data-l1key="isVisible"> {{Afficher}}</label> ${historic}</td>
    <td><span class="cmdTableState"></span></td>
    <td><button type="button" class="btn btn-default btn-xs cmdAction" data-action="configure" title="{{Configurer}}" aria-label="{{Configurer}}"><i class="fas fa-cogs"></i></button>
    <button type="button" class="btn btn-default btn-xs cmdAction" data-action="test"><i class="fas fa-rss"></i> {{Tester}}</button></td>`
  const types = {binary: '{{Binaire}}', numeric: '{{Numérique}}', string: '{{Texte}}', slider: '{{Curseur}}', other: '{{Autre}}'}
  row.querySelector('.label').textContent = (info ? '{{Info}}' : '{{Action}}') + ' / ' + (types[cmd.subType] || cmd.subType)
  const state = row.querySelector('.cmdTableState')
  if (info) {
    state.dataset.cmd_id = Number(cmd.id)
    state.textContent = cmd.state == null || cmd.state === '' ? '—' : String(cmd.state) + (cmd.unite ? ' ' + cmd.unite : '')
    state.title = cmd.collectDate || ''
  }
  document.querySelector('#tcAdmin #table_cmd tbody').appendChild(row)
  row.setJeeValues({id:Number(cmd.id), name:cmd.name, isVisible:cmd.isVisible, isHistorized:cmd.isHistorized}, '.cmdAttr')
}