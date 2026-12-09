CREATE TABLE IF NOT EXISTS ticket_verifications (
    verification_id     BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    ticket_id           INT UNSIGNED NOT NULL,
    verified_by         INT UNSIGNED NULL,
    verification_method ENUM('SCAN','TERMINAL') NOT NULL,
    verification_result ENUM('VALID','ALREADY_VERIFIED','INVALID') NOT NULL,
    verified_at         DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (verification_id),
    KEY idx_ticket_verifications_ticket (ticket_id, verified_at),
    KEY idx_ticket_verifications_actor (verified_by, verified_at),
    CONSTRAINT fk_ticket_verifications_ticket FOREIGN KEY (ticket_id) REFERENCES tickets(ticket_id)
        ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_ticket_verifications_user FOREIGN KEY (verified_by) REFERENCES users(user_id)
        ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE=InnoDB;
