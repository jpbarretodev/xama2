<?php

// ALTERAÇÃO: adaptador HTTP mínimo para a classe Login existente, sem modificar sua lógica.
require_once __DIR__ . "/login_usuario.php";
// ALTERAÇÃO: dispara a rotina pelo serviço após a autenticação, sem acessar o banco pelo endpoint.
require_once __DIR__ . "/../protocolo/services/Protocolo.php";
header("Content-Type: application/json; charset=utf-8");

$dados = json_decode(file_get_contents("php://input"), true);
$dados = is_array($dados) ? $dados : $_POST;
$acao = $dados["acao"] ?? "";

try {
    if ($acao === "status") {
        if (empty($_SESSION["user"])) {
            http_response_code(401);
            echo json_encode(["error" => "Sessão não iniciada"]);
            exit;
        }
        $utilsDb = new UtilsDb(DataBaseConnection::getConnection());
        echo json_encode(["usuario" => $utilsDb->get_usuario((string) $_SESSION["user"])]);
        exit;
    }

    if ($acao === "logout") {
        (new Login("", null))->logout_usuario();
        echo json_encode(["sucesso" => "Sessão encerrada"]);
        exit;
    }

    if ($acao !== "login" || empty($dados["codigo"])) {
        http_response_code(400);
        echo json_encode(["error" => "Informe o código de acesso"]);
        exit;
    }

    // ALTERAÇÃO: o código vai somente para a classe existente; o hashh não sai na resposta.
    $login = new Login((string) $dados["codigo"], null);
    if (!$login->login_usuario()) {
        http_response_code(401);
        echo json_encode(["error" => "Código de acesso inválido"]);
        exit;
    }

    // ALTERAÇÃO: o primeiro login do dia atualiza os atrasados globalmente; falha não invalida o login.
    try {
        (new Protocolo())->setProtocolosAtrasados();
    } catch (Throwable $erro) {
        // Sem data registrada no controle, um próximo login pode tentar novamente.
        error_log("Falha ao atualizar protocolos atrasados: " . $erro->getMessage());
    }

    $utilsDb = new UtilsDb(DataBaseConnection::getConnection());
    echo json_encode(["sucesso" => true, "usuario" => $utilsDb->get_usuario((string) $_SESSION["user"])]);
} catch (Throwable $erro) {
    error_log($erro->getMessage());
    http_response_code(500);
    echo json_encode(["error" => "Erro ao processar a autenticação"]);
}
?>
