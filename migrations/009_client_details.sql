-- Contact and billing address for clients, and proof that an order accepted the terms.
ALTER TABLE clients
    ADD COLUMN address VARCHAR(255) NOT NULL DEFAULT '' AFTER phone,
    ADD COLUMN city VARCHAR(100) NOT NULL DEFAULT '' AFTER address,
    ADD COLUMN state VARCHAR(100) NOT NULL DEFAULT '' AFTER city,
    ADD COLUMN country VARCHAR(100) NOT NULL DEFAULT '' AFTER state;
ALTER TABLE orders
    ADD COLUMN terms_accepted_at DATETIME NULL;
