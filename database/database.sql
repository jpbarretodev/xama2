CREATE DATABASE IF NOT EXISTS testecartorio
  DEFAULT CHARACTER SET utf8mb4
  DEFAULT COLLATE utf8mb4_unicode_ci;

USE testecartorio;

CREATE TABLE IF NOT EXISTS protocolos (
    id INT PRIMARY KEY AUTO_INCREMENT,
    codigo VARCHAR(50) NOT NULL,
    servico VARCHAR(70) NOT NULL,
    descricao VARCHAR(200) NOT NULL,
    data_abertura DATETIME NOT NULL,
    situacao INT NOT NULL DEFAULT 1,
    custas DECIMAL(10, 2) NOT NULL DEFAULT 0.00,
    pagamento TINYINT(1) NOT NULL DEFAULT 0,
    responsavel VARCHAR(100) NOT NULL,
    UNIQUE INDEX uk_codigo_responsavel (codigo, responsavel),
    INDEX idx_data_responsavel (data_abertura, responsavel)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS apresentantes (
    id INT PRIMARY KEY AUTO_INCREMENT,
    nome VARCHAR(100) NOT NULL,
    documento VARCHAR(20) NULL,
    id_protocolo INT NOT NULL,
    INDEX idx_apresentantes_protocolo (id_protocolo),
    FOREIGN KEY (id_protocolo) REFERENCES protocolos(id)
        ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS execucao_atrasados (
    chave VARCHAR(50) PRIMARY KEY,
    ultima_execucao DATE NULL
) ENGINE=InnoDB;
