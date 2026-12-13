<?php

require_once __DIR__ . "/../protocolo/services/Protocolo.php";

class apiProtocolo {
    private Protocolo $protocolo;
    private string $metodo;
    private array $dados;

    public function __construct(string $metodo, array $dados) {
        $this->protocolo = new Protocolo();
        $this->metodo = $metodo;
        $this->dados = $dados;
    }

    // ALTERAÇÃO: valida campos por ação; valores numéricos zero continuam válidos.
    private function exigirDados(array $campos): bool {
        foreach ($campos as $campo) {
            if (!array_key_exists($campo, $this->dados) || $this->dados[$campo] === "" || $this->dados[$campo] === null) {
                http_response_code(400);
                echo json_encode(["error" => "Campo obrigatório ausente: $campo"]);
                return false;
            }
        }
        return true;
    }

    // ALTERAÇÃO: identidade vem da sessão e não de um campo editável da requisição.
    private function responsavel(): string { return (string) $_SESSION["user"]; }

    private function set_protocolo(): void {
        $ok = $this->protocolo->setProtocolo(
            // ALTERAÇÃO: data/hora é gerada pelo serviço; não vem no payload do frontend.
            $this->dados["apresentantes"], $this->dados["servico"],
            $this->dados["descricao"], (string) $this->dados["custas"],
            // ALTERAÇÃO: preserva o valor recebido para o serviço validar 0/1 antes de converter.
            $this->dados["pagamento"], $this->responsavel()
        );
        http_response_code($ok ? 201 : 400);
        echo json_encode($ok ? ["sucesso" => "Protocolo cadastrado"] : ["error" => "Não foi possível cadastrar o protocolo"]);
    }

    // ALTERAÇÃO: status HTTP e JSON de erro são consistentes nas atualizações.
    private function atualizar(string $mensagem, callable $acao): void {
        $ok = (bool) $acao();
        http_response_code($ok ? 200 : 404);
        echo json_encode($ok ? ["sucesso" => $mensagem] : ["error" => "Protocolo não encontrado ou sem alteração"]);
    }

    public function execute_api_protocolos(): void {
        // ALTERAÇÃO: bloqueia operações sem sessão; o projeto ainda precisa de um fluxo de login.
        if (empty($_SESSION["user"])) {
            http_response_code(401);
            echo json_encode(["error" => "Sessão de usuário não iniciada"]);
            return;
        }
        switch ($this->metodo) {
            case "cadastrar":
                // ALTERAÇÃO: data deixou de ser campo obrigatório porque o serviço usa o horário local.
                if ($this->exigirDados(["apresentantes", "servico", "descricao", "custas", "pagamento"])) $this->set_protocolo();
                break;
            case "setCustas":
                if ($this->exigirDados(["codigoProtocolo", "custas"])) $this->atualizar("Custas atualizadas", fn() => $this->protocolo->updateCustas($this->dados["codigoProtocolo"], $this->responsavel(), (string) $this->dados["custas"]));
                break;
            case "setPagamento":
                if ($this->exigirDados(["codigoProtocolo", "pago"])) $this->atualizar("Pagamento atualizado", fn() => $this->protocolo->updatePagamento($this->dados["codigoProtocolo"], $this->responsavel(), (string) $this->dados["pago"]));
                break;
            case "setSituacao":
                if ($this->exigirDados(["codigoProtocolo", "situacao"])) $this->atualizar("Situação atualizada", fn() => $this->protocolo->updateSituacao($this->dados["codigoProtocolo"], $this->responsavel(), $this->dados["situacao"]));
                break;
            case "updateDescricao":
                if($this->exigirDados(["codigoProtocolo", "descricao"])) $this->atualizar("Descricao atualizada", fn() =>
                $this->protocolo->updateDescricao($this->dados["codigoProtocolo"], $this->responsavel(), (string) $this->dados["descricao"]));
                break;
            case "buscar":
                if ($this->exigirDados(["codigoProtocolo"])) {
                    $protocolo = $this->protocolo->getProtocolo($this->dados["codigoProtocolo"], $this->responsavel());
                    http_response_code(empty($protocolo) ? 404 : 200);
                    echo json_encode(empty($protocolo) ? ["error" => "Protocolo não encontrado"] : ["sucesso" => $protocolo]);
                }
                break;
            case "buscarSituacao":
                if ($this->exigirDados(["situacao"])) {
                    $protocolos = $this->protocolo->getProtocoloSituacao((string) $this->dados["situacao"], $this->responsavel());
                    echo json_encode(["sucesso" => $protocolos]);
                }
                break;
            case "setAtrasados":
                $this->atualizar("Protocolos atrasados atualizados", fn() => $this->protocolo->setProtocolosAtrasados());
                break;
            default:
                http_response_code(404);
                echo json_encode(["error" => "Ação inválida"]);
        }
    }
}
?>
