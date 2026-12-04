<?php

session_start();

require_once __DIR__ . "/../utils/UtilsDb.php";
require_once __DIR__ . "/../database/connection.php";

class Login {

    private string $senha;
    private string $hashh;
    private string $permissao;

    public function __construct(string $senha, ?string $permissao) {
        $this->senha = $senha;
        $this->permissao = $permissao ?? "";
    }

    public function login_usuario() {
        $utils_db = new UtilsDb(DataBaseConnection::getConnection());
        $hashh = $utils_db->get_hashh_usuario($this->senha);
        if (is_null($hashh)) return null;

        $this->hashh = $hashh;
        $_SESSION["user"] = $this->hashh;

        return true;
    }

    public function logout_usuario() {
        unset($_SESSION);
        session_destroy();
        return true;
    }
}
?>
