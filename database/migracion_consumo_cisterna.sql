-- =============================================================
-- Migración (diciembre 2026): el consumo descuenta litros del
-- nivel de una cisterna.
--   * tomas.id_cisterna     -> cisterna que se usa por omisión con cada toma
--   * consumos.id_cisterna  -> cisterna de la que salió el agua de ese consumo
--   * lecturas.id_consumo   -> la lectura fue generada automáticamente por un consumo
-- Ejecutar UNA sola vez sobre una base que ya tenga simcra.sql.
-- =============================================================

ALTER TABLE tomas ADD COLUMN id_cisterna INT NULL;
ALTER TABLE tomas ADD CONSTRAINT fk_toma_cist FOREIGN KEY (id_cisterna) REFERENCES cisternas(id_cisterna) ON DELETE SET NULL;

ALTER TABLE consumos ADD COLUMN id_cisterna INT NULL;
ALTER TABLE consumos ADD CONSTRAINT fk_cons_cist FOREIGN KEY (id_cisterna) REFERENCES cisternas(id_cisterna) ON DELETE SET NULL;

ALTER TABLE lecturas ADD COLUMN id_consumo INT NULL;
ALTER TABLE lecturas ADD CONSTRAINT fk_lect_cons FOREIGN KEY (id_consumo) REFERENCES consumos(id_consumo) ON DELETE CASCADE;

-- Cisterna predeterminada de cada toma (se puede cambiar en "Cisternas y tomas")
UPDATE tomas SET id_cisterna = 1 WHERE id_toma IN (1, 3);
UPDATE tomas SET id_cisterna = 2 WHERE id_toma = 2;
