// ALTERAÇÃO: cliente da interface de teste; usa cookies de sessão do mesmo servidor.
const apiRoot = "../api";
const loginEndpoint = "../login/endpoint.php";
const $ = (selector, root = document) => root.querySelector(selector);
const loginPanel = $("#login-panel");
const appPanel = $("#app-panel");
const toast = $("#toast");
let toastTimer;

function notify(message, type = "success") {
  toast.textContent = message;
  toast.className = `toast show ${type}`;
  clearTimeout(toastTimer);
  toastTimer = setTimeout(() => toast.className = "toast", 4200);
}

async function request(url, method = "GET", body = undefined) {
  const options = { method, credentials: "same-origin", headers: {} };
  if (body !== undefined) {
    options.headers["Content-Type"] = "application/json";
    options.body = JSON.stringify(body);
  }
  const response = await fetch(url, options);
  const result = await response.json().catch(() => ({}));
  if (!response.ok) throw new Error(result.error || `Falha HTTP ${response.status}`);
  return result;
}

function showApp(name) {
  loginPanel.hidden = true;
  appPanel.hidden = false;
  $("#user-area").hidden = false;
  $("#user-name").textContent = name || "Usuário";
}

function showLogin() {
  loginPanel.hidden = false;
  appPanel.hidden = true;
  $("#user-area").hidden = true;
}

function addPresenter(name = "", documentId = "") {
  const row = document.createElement("div");
  row.className = "presenter-row";
  row.innerHTML = `<label>Nome<input class="presenter-name" maxlength="100" required></label>
    <label>Documento<input class="presenter-document" maxlength="20"></label>
    <button type="button" class="button ghost remove-presenter" aria-label="Remover apresentante">Remover</button>`;
  $(".presenter-name", row).value = name;
  $(".presenter-document", row).value = documentId;
  $(".remove-presenter", row).addEventListener("click", () => {
    if ($$(".presenter-row").length <= 1) return notify("O protocolo precisa de ao menos um apresentante.", "error");
    row.remove();
  });
  $("#presenters").append(row);
}

const $$ = (selector, root = document) => [...root.querySelectorAll(selector)];

function statusNumber(label) {
  return ({ "Em aberto": 1, "Concluído": 2, "Cancelado": 3, "Atrasado": 4 })[label] || 1;
}

function appendText(parent, tag, value, className = "") {
  const node = document.createElement(tag);
  if (className) node.className = className;
  node.textContent = value ?? "—";
  parent.append(node);
  return node;
}

function renderProtocols(protocols) {
  const list = $("#protocol-list");
  list.replaceChildren();
  if (!protocols.length) return appendText(list, "p", "Nenhum protocolo encontrado.", "muted");

  protocols.forEach(protocol => {
    const card = document.createElement("article");
    card.className = "protocol-card";
    appendText(card, "strong", protocol.codigo);
    appendText(card, "p", `${protocol.servico} · ${protocol.data_abertura} · ${protocol.situacao}`);
    appendText(card, "p", `Custas: R$ ${Number(protocol.custas || 0).toFixed(2)} · ${Number(protocol.pagamento) === 1 ? "Pago" : "Não pago"}`);
    const actions = document.createElement("div");
    actions.className = "card-actions";
    const open = document.createElement("button");
    open.type = "button";
    open.className = "button secondary";
    open.textContent = "Abrir detalhes";
    open.addEventListener("click", () => searchProtocol(protocol.codigo));
    actions.append(open);

    // ALTERAÇÃO: caixa marca/desmarca pagamento enviando sempre 1 ou 0.
    const pay = document.createElement("button");
    pay.type = "button";
    pay.className = "button ghost";
    pay.textContent = Number(protocol.pagamento) === 1 ? "Marcar não pago" : "Marcar pago";
    pay.addEventListener("click", async () => {
      pay.disabled = true;
      try {
        await request(`${apiRoot}/protocolo/setPagamento`, "PUT", { codigoProtocolo: protocol.codigo, pago: Number(protocol.pagamento) === 1 ? 0 : 1 });
        notify("Pagamento atualizado.");
        await loadProtocols();
      } catch (error) { notify(error.message, "error"); }
      finally { pay.disabled = false; }
    });
    actions.append(pay);
    card.append(actions);
    list.append(card);
  });
}

async function loadProtocols() {
  const situacao = $("#status-filter").value;
  const result = await request(`${apiRoot}/protocolo/buscar/situacao?situacao=${encodeURIComponent(situacao)}`);
  renderProtocols(result.sucesso || []);
}

async function searchProtocol(code) {
  $("#search-code").value = code;
  const result = await request(`${apiRoot}/protocolo/buscar?codigoProtocolo=${encodeURIComponent(code)}`);
  renderDetail(result.sucesso);
}

function renderDetail(protocol) {
  const target = $("#protocol-detail");
  target.replaceChildren();
  if (!protocol) return;
  const box = document.createElement("div");
  box.className = "detail-box";
  const details = [
    ["Código", protocol.codigo], ["Serviço", protocol.servico], ["Descrição", protocol.descricao],
    ["Abertura", protocol.data_abertura], ["Situação", protocol.situacao],
    ["Pagamento", protocol.pagamento], ["Custas", `R$ ${Number(protocol.custas || 0).toFixed(2)}`]
  ];
  const dl = document.createElement("dl");
  details.forEach(([term, value]) => { appendText(dl, "dt", term); appendText(dl, "dd", value); });
  box.append(dl);
  appendText(box, "h3", "Apresentantes");
  (protocol.apresentantes || []).forEach(person => appendText(box, "p", `${person.nome}${person.documento ? ` · ${person.documento}` : ""}`));

  const form = document.createElement("form");
  form.className = "detail-actions";
  // ALTERAÇÃO: inclui edição de descrição no formulário de teste da rota PUT upDescricao.
  form.innerHTML = `<label class="wide">Descrição<textarea name="descricao" maxlength="200" required></textarea></label>
    <label>Custas<input name="custas" type="number" min="0" step="0.01" required></label>
    <label class="checkbox"><input name="pagamento" type="checkbox"><span>Pago</span></label>
    <label>Situação<select name="situacao"><option value="1">Em aberto</option><option value="2">Concluído</option><option value="3">Cancelado</option><option value="4" disabled>Atrasado (automático)</option></select></label>
    <button class="button wide" type="submit">Salvar alterações</button>`;
  form.elements.custas.value = Number(protocol.custas || 0).toFixed(2);
  form.elements.descricao.value = protocol.descricao || "";
  form.elements.pagamento.checked = String(protocol.pagamento).toLowerCase() === "pago" || Number(protocol.pagamento) === 1;
  form.elements.situacao.value = String(statusNumber(protocol.situacao));
  form.addEventListener("submit", async event => {
    event.preventDefault();
    const button = $("button[type=submit]", form);
    button.disabled = true;
    try {
      const payments = String(protocol.pagamento).toLowerCase() === "pago" || Number(protocol.pagamento) === 1 ? 1 : 0;
      const newPayment = form.elements.pagamento.checked ? 1 : 0;
      const oldStatus = statusNumber(protocol.situacao);
      const newStatus = Number(form.elements.situacao.value);
      const tasks = [];
      // ALTERAÇÃO: chama o endpoint somente quando a descrição realmente mudou.
      const newDescription = form.elements.descricao.value.trim();
      if (newDescription !== String(protocol.descricao || "").trim()) {
        tasks.push(request(`${apiRoot}/protocolo/upDescricao`, "PUT", { codigoProtocolo: protocol.codigo, descricao: newDescription }));
      }
      if (Number(form.elements.custas.value) !== Number(protocol.custas)) tasks.push(request(`${apiRoot}/protocolo/setCustas`, "PUT", { codigoProtocolo: protocol.codigo, custas: form.elements.custas.value }));
      if (newPayment !== payments) tasks.push(request(`${apiRoot}/protocolo/setPagamento`, "PUT", { codigoProtocolo: protocol.codigo, pago: newPayment }));
      if (newStatus !== oldStatus) tasks.push(request(`${apiRoot}/protocolo/setSituacao`, "PUT", { codigoProtocolo: protocol.codigo, situacao: newStatus }));
      if (!tasks.length) return notify("Nenhuma alteração foi feita.");
      await Promise.all(tasks);
      notify("Alterações salvas.");
      await searchProtocol(protocol.codigo);
      await loadProtocols();
    } catch (error) { notify(error.message, "error"); }
    finally { button.disabled = false; }
  });
  box.append(form);
  target.append(box);
}

// ALTERAÇÃO: autentica pela ponte HTTP sem enviar o hashh ao navegador.
$("#login-form").addEventListener("submit", async event => {
  event.preventDefault();
  const button = $("#login-button");
  button.disabled = true;
  try {
    const codigo = new FormData(event.currentTarget).get("codigo");
    const result = await request(loginEndpoint, "POST", { acao: "login", codigo });
    showApp(result.usuario || "Usuário");
    notify("Login realizado.");
    await loadProtocols();
  } catch (error) { notify(error.message, "error"); }
  finally { button.disabled = false; }
});

$("#logout").addEventListener("click", async () => {
  try { await request(loginEndpoint, "POST", { acao: "logout" }); }
  catch (error) { notify(error.message, "error"); }
  showLogin();
});

$("#add-presenter").addEventListener("click", () => addPresenter());
addPresenter();

$("#create-form").addEventListener("submit", async event => {
  event.preventDefault();
  const form = event.currentTarget;
  const button = $("#create-button");
  button.disabled = true; // Evita duplo clique enquanto a requisição está em andamento.
  const apresentantes = $$(".presenter-row").map(row => ({
    nome: $(".presenter-name", row).value.trim(),
    documento: $(".presenter-document", row).value.trim() || null
  }));
  try {
    const values = new FormData(form);
    await request(`${apiRoot}/protocolo`, "POST", {
      // ALTERAÇÃO: omite data; o serviço registra o instante local do cadastro.
      servico: values.get("servico"), descricao: values.get("descricao").trim(),
      custas: values.get("custas"), pagamento: form.elements.pagamento.checked ? 1 : 0, apresentantes
    });
    notify("Protocolo cadastrado.");
    form.reset();
    form.elements.custas.value = "0.00";
    $("#presenters").replaceChildren();
    addPresenter();
    await loadProtocols();
  } catch (error) { notify(error.message, "error"); }
  finally { button.disabled = false; }
});

$("#list-form").addEventListener("submit", async event => {
  event.preventDefault();
  try { await loadProtocols(); }
  catch (error) { notify(error.message, "error"); }
});

$("#search-form").addEventListener("submit", async event => {
  event.preventDefault();
  try { await searchProtocol($("#search-code").value.trim()); }
  catch (error) { $("#protocol-detail").replaceChildren(); notify(error.message, "error"); }
});

// ALTERAÇÃO: recupera a sessão existente quando a página é recarregada.
request(loginEndpoint, "POST", { acao: "status" }).then(result => {
  showApp(result.usuario || "Usuário");
  loadProtocols().catch(() => {});
}).catch(showLogin);
