ALTER TABLE `contract_templates`
    ADD COLUMN `is_active` TINYINT(1) NOT NULL DEFAULT 0 AFTER `is_default`;

UPDATE `contract_templates` ct
JOIN (
    SELECT MAX(id) AS id FROM `contract_templates` GROUP BY tenant_id
) latest ON latest.id = ct.id
SET ct.is_active = 1;

CREATE INDEX `idx_tenant_active` ON `contract_templates` (`tenant_id`, `is_active`);
