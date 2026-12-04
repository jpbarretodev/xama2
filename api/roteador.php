<?php

session_start();

require_once __DIR__ . "/apiAdmin.php";
require_once __DIR__ . "/apiProtocolo.php";

header('Content-Type: application/json; charset=utf-8');

class Roteador {

    private apiProtocolo $api_protocolo;
    private apiAdmin $api_admin;

    private array $rotas;
    private string $method;
    private string $uri;
    private string $rota;
    private string $rota_chamada;

    private array $code404 = ["error" => "Page not found"];

    public function __construct() {
        $this->rotas = require __DIR__ . "/routes.php";
        $this->method = $_SERVER['REQUEST_METHOD'];
        $this->uri = parse_url($_SERVER["REQUEST_URI"], PHP_URL_PATH);
        $this->rota = str_replace("/xama2/api", "", $this->uri);
        $this->rota_chamada = "$this->method $this->rota";
    }

    private function validarRota(): bool {
        if (!isset($this->rotas[$this->rota_chamada])) {
            http_response_code(404);
            echo json_encode($this->code404);
            return false;
        }
        return true;
    }

    private function recolherDados(): array {
        if ($this->method === "GET") {
            return empty($_GET) ? [] : $_GET;
        }

        if (in_array($this->method, ["POST", "PUT", "DELETE"])) {
            $json = json_decode(file_get_contents("php://input"), true);
            return is_array($json) ? $json : $_POST;
        }

        return [];
    }

    // Tornamos público para poder iniciar de fora da classe
    public function direcionarApi(): void {
        if (!$this->validarRota()) return;

        [$classe, $metodo_classe] = $this->rotas[$this->rota_chamada];

        switch ($classe) {
            case "apiProtocolo":
                $this->api_protocolo = new apiProtocolo($metodo_classe, $this->recolherDados());
                // Chamada que estava faltando:
                $this->api_protocolo->execute_api_protocolos();
                break;

            case "apiAdmin":
                // ALTERAÇÃO: devolve status explícito enquanto a API administrativa não existe.
                http_response_code(501);
                echo json_encode(["error" => "Operações administrativas ainda não implementadas"]);
                break;
        }
    }
}

$roteador = new Roteador();
// ALTERAÇÃO: falhas inesperadas retornam JSON consistente e detalhes ficam apenas no log do servidor.
try {
    $roteador->direcionarApi();
} catch (Throwable $erro) {
    error_log($erro->getMessage());
    http_response_code(500);
    echo json_encode(["error" => "Erro interno ao processar a requisição"]);
}
