-- Run this script in the Neon SQL Editor after selecting
-- the inventory_management database.
-- Neon databases are created in the Neon dashboard; CREATE DATABASE/USE
-- are intentionally not included here.

CREATE TABLE IF NOT EXISTS products (
    id INTEGER GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    name VARCHAR(150) NOT NULL,
    sku VARCHAR(80) NOT NULL UNIQUE,
    category VARCHAR(100) NOT NULL DEFAULT '',
    quantity INTEGER NOT NULL DEFAULT 0,
    price NUMERIC(12,2) NOT NULL DEFAULT 0,
    low_stock_threshold INTEGER NOT NULL DEFAULT 5,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
);

-- Keep updated_at current whenever a product row is updated.
CREATE OR REPLACE FUNCTION set_products_updated_at()
RETURNS TRIGGER AS $$
BEGIN
    NEW.updated_at = CURRENT_TIMESTAMP;
    RETURN NEW;
END;
$$ LANGUAGE plpgsql;

DROP TRIGGER IF EXISTS products_updated_at_trigger ON products;

CREATE TRIGGER products_updated_at_trigger
BEFORE UPDATE ON products
FOR EACH ROW
EXECUTE FUNCTION set_products_updated_at();

-- Demo rows are inserted only if their SKU does not already exist.
INSERT INTO products
    (name, sku, category, quantity, price, low_stock_threshold)
VALUES
    ('Wireless Mouse', 'WM-001', 'Electronics', 24, 1200, 5),
    ('Notebook', 'NB-002', 'Stationery', 8, 180, 10),
    ('USB-C Cable', 'UC-003', 'Accessories', 0, 650, 4)
ON CONFLICT (sku) DO NOTHING;
