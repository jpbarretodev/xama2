// ALTERAÇÃO: cliente do frontend interno; conserva a sessão do usuário em todas as chamadas.
const apiRoot = "../api";
const loginEndpoint = "../login/endpoint.php";
const $ = (selector, root = document) => root.querySelector(selector);
const $$ = (selector, root = document) => [...root.querySelectorAll(selector)];
const loginPanel = $("#login-panel");
const appPanel = $("#app-panel");
const toast = $("#toast");
let toastTimer;
let selectedStatus = 1;
let boardRequestId = 0;

const statusColumns = [
  { value: 1, label: "Em aberto", className: "open" },
  { value: 2, label: "Concluído", className: "done" },
  { value: 3, label: "Cancelado", className: "cancelled" },
  { value: 4, label: "Atrasado", className: "late" },
  { value: 5, label: "Aguardando pagamento", className: "waiting" }
];

function notify(message, type = "success") {
  toast.textContent = message;
  toast.className = `toast show ${type}`;
  clearTimeout(toastTimer);
  toastTimer = setTimeout(() => toast.className = "toast", 4200);
}

// ALTERAÇÃO: pede confirmação para mudanças de situação que não podem voltar para Em aberto.
function confirmAction({ title, message, confirmText = "Confirmar", danger = false }) {
  const dialog = $("#action-confirmation");
  const accept = $("#confirmation-accept");
  const cancel = $("#confirmation-cancel");
  $("#confirmation-title").textContent = title;
  $("#confirmation-message").textContent = message;
  accept.textContent = confirmText;
  accept.className = danger ? "button button-danger" : "button button-primary";

  return new Promise(resolve => {
    const finish = confirmed => {
      dialog.close();
      accept.onclick = null;
      cancel.onclick = null;
      dialog.oncancel = null;
      resolve(confirmed);
    };
    accept.onclick = () => finish(true);
    cancel.onclick = () => finish(false);
    dialog.oncancel = event => {
      event.preventDefault();
      finish(false);
    };
    dialog.showModal();
  });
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

// ALTERAÇÃO: troca entre quadro, cadastro e ficha sem misturar os respectivos formulários.
function showView(viewId) {
  $$(".page-view").forEach(view => { view.hidden = view.id !== viewId; });
  $$(".nav-item").forEach(item => item.classList.toggle("active", item.dataset.viewTarget === viewId));
  window.scrollTo({ top: 0, behavior: "smooth" });
}

function addPresenter(name = "", documentId = "") {
  const row = document.createElement("div");
  row.className = "presenter-row";
  row.innerHTML = `<label>Nome<input class="presenter-name" maxlength="100" required></label>
    <label>Documento<input class="presenter-document" maxlength="20"></label>
    <button type="button" class="button button-quiet remove-presenter" aria-label="Remover apresentante">Remover</button>`;
  $(".presenter-name", row).value = name;
  $(".presenter-document", row).value = documentId;
  $(".remove-presenter", row).addEventListener("click", () => {
    if ($$(".presenter-row").length <= 1) return notify("O protocolo precisa de ao menos um apresentante.", "error");
    row.remove();
  });
  $("#presenters").append(row);
}

function statusNumber(label) {
  // ALTERAÇÃO: inclui a situação automática de aguardo de pagamento.
  return ({ "Em aberto": 1, "Concluído": 2, "Cancelado": 3, "Atrasado": 4, "Aguardando Pagamento": 5 })[label] || 1;
}

// ALTERAÇÃO: lida com códigos numéricos da listagem e rótulos textuais da ficha.
function paymentNumber(value) {
  const labels = { "Não pago": 0, "Pago": 1, "Isento": 2 };
  if (Object.prototype.hasOwnProperty.call(labels, value)) return labels[value];
  const number = Number(value);
  return [0, 1, 2].includes(number) ? number : null;
}

// ALTERAÇÃO: exibe o significado do código de pagamento persistido.
function paymentLabel(value) {
  const number = paymentNumber(value);
  return number === null ? "Código de pagamento inválido" : ({ 0: "Não pago", 1: "Pago", 2: "Isento" })[number];
}

// ALTERAÇÃO: mascara os dígitos como reais, usando os dois últimos como centavos.
function formatCurrencyDigits(digits) {
  const boundedDigits = String(digits).replace(/\D/g, "").slice(0, 10);
  if (!boundedDigits) return "";
  const padded = boundedDigits.padStart(3, "0");
  const whole = padded.slice(0, -2).replace(/^0+(?=\d)/, "");
  return `${Number(whole).toLocaleString("pt-BR")},${padded.slice(-2)}`;
}

// ALTERAÇÃO: normaliza a exibição brasileira para o decimal com ponto exigido pelo serviço.
function currencyToApi(value) {
  const formatted = String(value ?? "").trim();
  return formatted ? formatted.replace(/\./g, "").replace(",", ".") : "";
}

// ALTERAÇÃO: apresenta valores existentes com a mesma formatação usada nos campos editáveis.
function formatCurrencyAmount(value) {
  const amount = Number(value);
  if (!Number.isFinite(amount) || amount < 0) return "0,00";
  return formatCurrencyDigits(String(Math.round(amount * 100))) || "0,00";
}

// ALTERAÇÃO: mantém a máscara enquanto digita e permite substituir o valor ao focar o campo.
function bindCurrencyMask(input) {
  input.addEventListener("input", () => {
    const cursor = input.selectionStart ?? input.value.length;
    const digitsBeforeCursor = input.value.slice(0, cursor).replace(/\D/g, "").length;
    const digits = input.value.replace(/\D/g, "").slice(0, 10);
    const formatted = formatCurrencyDigits(digits);
    input.value = formatted;

    let nextCursor = 0;
    let countedDigits = 0;
    const targetDigit = digitsBeforeCursor + Math.max(0, 3 - digits.length);
    while (nextCursor < formatted.length && countedDigits < targetDigit) {
      if (/\d/.test(formatted[nextCursor])) countedDigits++;
      nextCursor++;
    }
    input.setSelectionRange(nextCursor, nextCursor);
  });
  input.addEventListener("focus", () => input.select());
}

function appendText(parent, tag, value, className = "") {
  const node = document.createElement(tag);
  if (className) node.className = className;
  node.textContent = value ?? "—";
  parent.append(node);
  return node;
}

// ALTERAÇÃO: cartões horizontais deixam mais espaço para os dados de cada protocolo.
function renderBoard({ status, protocols = [], loading = false, error = null }) {
  const list = $("#protocol-list");
  list.replaceChildren();

  if (loading) {
    appendText(list, "p", "Carregando protocolos…", "list-message");
    return;
  }
  if (error) {
    appendText(list, "p", `Falha ao carregar: ${error}`, "list-message list-error");
    return;
  }
  if (protocols.length === 0) {
    appendText(list, "p", "Nenhum protocolo nesta situação.", "list-message");
    return;
  }

  protocols.forEach(protocol => {
    const card = document.createElement("article");
    card.className = `protocol-card card-${status.className}`;

    const main = document.createElement("div");
    main.className = "protocol-card-main";
    const heading = document.createElement("div");
    heading.className = "protocol-card-heading";
    appendText(heading, "strong", protocol.codigo, "protocol-code");
    appendText(heading, "span", status.label, `status-tag status-${status.value}`);
    main.append(heading);
    appendText(main, "h2", protocol.servico, "protocol-service");
    appendText(main, "p", `Abertura · ${protocol.data_abertura}`, "protocol-date");

    const details = document.createElement("div");
    details.className = "protocol-card-details";
    appendText(details, "span", paymentLabel(protocol.pagamento), `payment-tag payment-${paymentNumber(protocol.pagamento) ?? "unknown"}`);
    appendText(details, "strong", `R$ ${formatCurrencyAmount(protocol.custas || 0)}`, "protocol-cost");
    const open = document.createElement("button");
    open.type = "button";
    open.className = "button button-secondary button-small";
    open.textContent = "Abrir ficha →";
    open.addEventListener("click", () => searchProtocol(protocol.codigo));
    details.append(open);

    card.append(main, details);
    list.append(card);
  });
}

// ALTERAÇÃO: mostra somente a situação escolhida e mantém a rolagem dentro da lista.
async function loadBoard() {
  const list = $("#protocol-list");
  const alert = $("#board-alert");
  const status = statusColumns.find(item => item.value === selectedStatus) || statusColumns[0];
  const requestId = ++boardRequestId;
  list.setAttribute("aria-busy", "true");
  alert.hidden = true;
  $("#protocol-count").textContent = "";
  renderBoard({ status, loading: true });
  try {
    const result = await request(`${apiRoot}/protocolo/buscar/situacao?situacao=${status.value}`);
    if (requestId !== boardRequestId) return;
    const protocols = Array.isArray(result.sucesso) ? result.sucesso : [];
    renderBoard({ status, protocols });
    $("#protocol-count").textContent = `${protocols.length} protocolo${protocols.length === 1 ? "" : "s"}`;
  } catch (error) {
    if (requestId !== boardRequestId) return;
    renderBoard({ status, error: error.message || "Falha ao carregar os protocolos." });
    alert.textContent = "Não foi possível acessar a API. Confira se o Apache/PHP estão ativos e se sua sessão continua válida; depois tente atualizar a lista.";
    alert.hidden = false;
  } finally {
    if (requestId === boardRequestId) list.removeAttribute("aria-busy");
  }
}

// ALTERAÇÃO: seleciona a situação e destaca o filtro ativo no menu lateral.
function selectStatus(value) {
  selectedStatus = Number(value);
  const status = statusColumns.find(item => item.value === selectedStatus) || statusColumns[0];
  selectedStatus = status.value;
  $$(".situation-nav-item").forEach(button => {
    const active = Number(button.dataset.situation) === selectedStatus;
    button.classList.toggle("active", active);
    button.setAttribute("aria-pressed", String(active));
  });
  $("#current-status-title").textContent = status.label;
  showView("board-view");
  return loadBoard();
}

// ALTERAÇÃO: filtros de situação carregam apenas a categoria escolhida.
$$('.situation-nav-item').forEach(button => {
  button.addEventListener("click", () => selectStatus(button.dataset.situation));
});

async function searchProtocol(code) {
  const result = await request(`${apiRoot}/protocolo/buscar?codigoProtocolo=${encodeURIComponent(code)}`);
  renderDetail(result.sucesso);
  showView("edit-view");
}

function renderDetail(protocol) {
  const target = $("#protocol-detail");
  target.replaceChildren();
  if (!protocol) return;

  const detailHeader = document.createElement("div");
  detailHeader.className = "detail-header";
  const heading = document.createElement("div");
  appendText(heading, "p", protocol.codigo, "detail-code");
  appendText(heading, "p", `${protocol.servico} · ${protocol.data_abertura}`, "detail-subtitle");
  const status = document.createElement("span");
  status.className = `status-badge status-${statusNumber(protocol.situacao)}`;
  status.textContent = protocol.situacao;
  detailHeader.append(heading, status);
  target.append(detailHeader);

  const overview = document.createElement("dl");
  overview.className = "detail-overview";
  [["Descrição", protocol.descricao], ["Apresentantes", (protocol.apresentantes || []).map(person => `${person.nome}${person.documento ? ` · ${person.documento}` : ""}`).join("; ") || "—"], ["Pagamento", paymentLabel(protocol.pagamento)], ["Custas", `R$ ${formatCurrencyAmount(protocol.custas || 0)}`]].forEach(([term, value]) => {
    appendText(overview, "dt", term);
    appendText(overview, "dd", value);
  });
  target.append(overview);

  const form = document.createElement("form");
  form.className = "detail-actions";
  // ALTERAÇÃO: o formulário de edição fica nesta tela própria e mantém o aguardo como status automático.
  // ALTERAÇÃO: Em aberto não pode ser selecionado como destino; se já for o status atual, é exibido desabilitado.
  const currentStatus = statusNumber(protocol.situacao);
  const currentOpenStatus = currentStatus === 1
    ? '<option value="1" selected disabled>Em aberto (situação atual)</option>'
    : "";
  // ALTERAÇÃO: não permite selecionar Não pago; mantém esse valor apenas como estado atual quando aplicável.
  const currentUnpaidPayment = paymentNumber(protocol.pagamento) === 0
    ? '<option value="0" selected disabled>Não pago (situação atual)</option>'
    : "";
  form.innerHTML = `<label class="wide">Descrição<textarea name="descricao" maxlength="200" required></textarea></label>
    <label>Custas<input name="custas" type="text" inputmode="numeric" maxlength="13" autocomplete="off" required></label>
    <label>Pagamento<select name="pagamento" required>${currentUnpaidPayment}<option value="1">Pago</option><option value="2">Isento</option></select></label>
    <label>Situação<select name="situacao">${currentOpenStatus}<option value="2">Concluído</option><option value="3">Cancelado</option><option value="4" disabled>Atrasado (automático)</option><option value="5" disabled>Aguardando Pagamento (automático)</option></select></label>
    <div class="form-actions wide"><button class="button button-primary" type="submit">Salvar alterações</button></div>`;
  form.elements.custas.value = formatCurrencyAmount(protocol.custas || 0);
  bindCurrencyMask(form.elements.custas);
  form.elements.descricao.value = protocol.descricao || "";
  form.elements.pagamento.value = String(paymentNumber(protocol.pagamento) ?? "");
  form.elements.situacao.value = String(statusNumber(protocol.situacao));
  if (statusNumber(protocol.situacao) === 5 && paymentNumber(protocol.pagamento) === 0) {
    form.elements.situacao.querySelector('option[value="2"]').disabled = true;
  }

  form.addEventListener("submit", async event => {
    event.preventDefault();
    const button = $("button[type=submit]", form);
    button.disabled = true;
    try {
      const oldPayment = paymentNumber(protocol.pagamento);
      const newPayment = form.elements.pagamento.value === "" ? null : Number(form.elements.pagamento.value);
      const oldStatus = statusNumber(protocol.situacao);
      const newStatus = Number(form.elements.situacao.value);
      const willAutoConclude = oldStatus === 5 && oldPayment !== 1 && newPayment === 1;
      // ALTERAÇÃO: confirmação antecede qualquer gravação dos campos do formulário.
      if (newStatus === 3 && oldStatus !== 3) {
        const confirmed = await confirmAction({
          title: "Cancelar protocolo?",
          message: willAutoConclude
            ? "Você também marcou o pagamento como pago, o que pode concluir este protocolo automaticamente. Confirma as alterações?"
            : "Confirma o cancelamento? Depois desta ação, o protocolo não poderá voltar para Em aberto.",
          confirmText: "Confirmar cancelamento",
          danger: true
        });
        if (!confirmed) return;
      } else if (newStatus === 2 && oldStatus !== 2) {
        const confirmed = await confirmAction({
          title: "Concluir protocolo?",
          message: "Confirma a conclusão? Se ainda estiver não pago quando a situação for atualizada, o sistema o moverá para Aguardando pagamento. Depois, não poderá voltar para Em aberto.",
          confirmText: "Confirmar conclusão"
        });
        if (!confirmed) return;
      } else if (willAutoConclude) {
        const confirmed = await confirmAction({
          title: "Concluir protocolo ao marcar como pago?",
          message: "Pela regra do sistema, marcar como pago concluirá automaticamente este protocolo. Confirma?",
          confirmText: "Marcar como pago e concluir"
        });
        if (!confirmed) return;
      }
      const tasks = [];
      const newDescription = form.elements.descricao.value.trim();
      if (newDescription !== String(protocol.descricao || "").trim()) {
        tasks.push(request(`${apiRoot}/protocolo/upDescricao`, "PUT", { codigoProtocolo: protocol.codigo, descricao: newDescription }));
      }
      const newCustas = currencyToApi(form.elements.custas.value);
      if (Number(newCustas) !== Number(protocol.custas)) {
        tasks.push(request(`${apiRoot}/protocolo/setCustas`, "PUT", { codigoProtocolo: protocol.codigo, custas: newCustas }));
      }
      if (newPayment !== oldPayment) {
        tasks.push(request(`${apiRoot}/protocolo/setPagamento`, "PUT", { codigoProtocolo: protocol.codigo, pago: newPayment }));
      }
      if (newStatus !== oldStatus) {
        tasks.push(request(`${apiRoot}/protocolo/setSituacao`, "PUT", { codigoProtocolo: protocol.codigo, situacao: newStatus }));
      }
      if (!tasks.length) return notify("Nenhuma alteração foi feita.");
      await Promise.all(tasks);
      notify("Alterações salvas.");
      await searchProtocol(protocol.codigo);
      await loadBoard();
    } catch (error) {
      notify(error.message, "error");
    } finally {
      button.disabled = false;
    }
  });
  target.append(form);
}

// ALTERAÇÃO: navegação principal abre uma view por vez; o quadro é atualizado ao retornar a ele.
$$('[data-view-target]').forEach(button => {
  button.addEventListener("click", () => {
    const viewId = button.dataset.viewTarget;
    showView(viewId);
    if (viewId === "board-view") loadBoard().catch(error => notify(error.message, "error"));
  });
});

// ALTERAÇÃO: autentica pela ponte existente sem enviar a identificação interna ao navegador.
$("#login-form").addEventListener("submit", async event => {
  event.preventDefault();
  const button = $("#login-button");
  button.disabled = true;
  try {
    const codigo = new FormData(event.currentTarget).get("codigo");
    const result = await request(loginEndpoint, "POST", { acao: "login", codigo });
    showApp(result.usuario || "Usuário");
    showView("board-view");
    notify("Login realizado.");
    await loadBoard();
  } catch (error) {
    notify(error.message, "error");
  } finally {
    button.disabled = false;
  }
});

$("#logout").addEventListener("click", async () => {
  try {
    await request(loginEndpoint, "POST", { acao: "logout" });
  } catch (error) {
    notify(error.message, "error");
  }
  showLogin();
});

$("#add-presenter").addEventListener("click", () => addPresenter());
addPresenter();

// ALTERAÇÃO: a máscara de custas é compartilhada pelo cadastro e pela ficha de edição.
bindCurrencyMask($('#create-form [name="custas"]'));

$("#create-form").addEventListener("submit", async event => {
  event.preventDefault();
  const form = event.currentTarget;
  const button = $("#create-button");
  button.disabled = true;
  const apresentantes = $$(".presenter-row").map(row => ({
    nome: $(".presenter-name", row).value.trim(),
    documento: $(".presenter-document", row).value.trim() || null
  }));

  try {
    const values = new FormData(form);
    await request(`${apiRoot}/protocolo`, "POST", {
      servico: values.get("servico"),
      descricao: values.get("descricao").trim(),
      // ALTERAÇÃO: envia custas no formato decimal esperado pelo backend.
      custas: currencyToApi(values.get("custas")),
      pagamento: Number(values.get("pagamento")),
      apresentantes
    });
    notify("Protocolo cadastrado.");
    form.reset();
    form.elements.custas.value = "0,00";
    $("#presenters").replaceChildren();
    addPresenter();
    // ALTERAÇÃO: após cadastrar, abre a lista de protocolos em aberto, onde o registro novo aparece.
    await selectStatus(1);
  } catch (error) {
    notify(error.message, "error");
  } finally {
    button.disabled = false;
  }
});

$("#refresh-board").addEventListener("click", () => {
  loadBoard().catch(error => notify(error.message, "error"));
});

$("#search-form").addEventListener("submit", async event => {
  event.preventDefault();
  try {
    await searchProtocol($("#search-code").value.trim());
  } catch (error) {
    notify(error.message, "error");
  }
});

// ALTERAÇÃO: recupera sessão existente e inicia no quadro ao recarregar a página.
request(loginEndpoint, "POST", { acao: "status" }).then(result => {
  showApp(result.usuario || "Usuário");
  showView("board-view");
  loadBoard().catch(error => notify(error.message, "error"));
}).catch(showLogin);
