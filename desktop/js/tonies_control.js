function addCmdToTable(cmd) {
  const row = document.createElement('tr');
  row.className = 'cmd';
  row.dataset.cmd_id = Number(cmd.id);
  row.innerHTML = `<td><input type="hidden" class="cmdAttr" data-l1key="id"><input class="cmdAttr form-control" data-l1key="name"></td>
    <td><input type="checkbox" class="cmdAttr" data-l1key="isVisible"></td>
    <td><span class="cmdAttr" data-l1key="htmlstate"></span></td>
    <td><a class="btn btn-default cmdAction" data-action="configure">Configurer</a></td>`;
  document.querySelector('#table_cmd tbody').appendChild(row);
  row.setJeeValues(cmd,'.cmdAttr');
}
