-- Dedicated delivery-agent role and per-order assignment.
INSERT INTO roles (slug, name, description)
VALUES ('delivery_agent', 'Delivery Agent', 'Deliver assigned orders and request customer delivery confirmation')
ON DUPLICATE KEY UPDATE name = VALUES(name), description = VALUES(description);

ALTER TABLE orders
    ADD COLUMN delivery_agent_id INT UNSIGNED NULL AFTER billing_address_id,
    ADD KEY idx_orders_delivery_agent (delivery_agent_id),
    ADD CONSTRAINT fk_orders_delivery_agent FOREIGN KEY (delivery_agent_id) REFERENCES users(id) ON DELETE SET NULL;
