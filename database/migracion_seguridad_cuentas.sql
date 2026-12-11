-- =============================================================
-- Migración (diciembre 2026): seguridad de cuentas
--   * debe_cambiar       -> obliga a cambiar la contraseña inicial/temporal al entrar
--   * intentos_fallidos  -> contador de inicios de sesión fallidos de la cuenta
--   * bloqueado_hasta    -> la cuenta queda bloqueada 15 min tras 5 fallos
-- Ejecutar UNA sola vez.
-- =============================================================

ALTER TABLE usuarios ADD COLUMN debe_cambiar TINYINT(1) NOT NULL DEFAULT 0;
ALTER TABLE usuarios ADD COLUMN intentos_fallidos INT NOT NULL DEFAULT 0;
ALTER TABLE usuarios ADD COLUMN bloqueado_hasta DATETIME NULL;
