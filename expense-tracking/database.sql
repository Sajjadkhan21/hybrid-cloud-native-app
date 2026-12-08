
-- Cloud Spark Expense Tracking
-- PostgreSQL / Neon Database

-- Create a separate schema for Expense Tracking.
CREATE SCHEMA IF NOT EXISTS expense;

-- Use the Expense schema.
SET search_path TO expense;

-- Create transactions table.
CREATE TABLE IF NOT EXISTS expense.transactions (
    id INTEGER GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    title VARCHAR(120) NOT NULL,
    amount NUMERIC(12,2) NOT NULL CHECK (amount > 0),
    type VARCHAR(10) NOT NULL
        CHECK (type IN ('income', 'expense')),
    category VARCHAR(80) NOT NULL,
    transaction_date DATE NOT NULL,
    notes VARCHAR(500),
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

-- Indexes for faster filtering.
CREATE INDEX IF NOT EXISTS idx_expense_date
ON expense.transactions(transaction_date);

CREATE INDEX IF NOT EXISTS idx_expense_type_category
ON expense.transactions(type, category);

-- Automatically update updated_at when a record changes.
CREATE OR REPLACE FUNCTION expense.update_transaction_timestamp()
RETURNS TRIGGER AS $$
BEGIN
    NEW.updated_at = CURRENT_TIMESTAMP;
    RETURN NEW;
END;
$$ LANGUAGE plpgsql;

DROP TRIGGER IF EXISTS trg_update_transaction_timestamp
ON expense.transactions;

CREATE TRIGGER trg_update_transaction_timestamp
BEFORE UPDATE ON expense.transactions
FOR EACH ROW
EXECUTE FUNCTION expense.update_transaction_timestamp();

-- Insert sample records only if they do not already exist.
INSERT INTO expense.transactions
(title, amount, type, category, transaction_date, notes)
SELECT
    'Monthly salary', 85000.00, 'income', 'Salary',
    CURRENT_DATE, 'Monthly income sample'
WHERE NOT EXISTS (
    SELECT 1 FROM expense.transactions
    WHERE title = 'Monthly salary'
      AND type = 'income'
      AND category = 'Salary'
);

INSERT INTO expense.transactions
(title, amount, type, category, transaction_date, notes)
SELECT
    'Grocery shopping', 6800.00, 'expense', 'Food & Dining',
    DATE '2026-11-03', 'Weekly groceries'
WHERE NOT EXISTS (
    SELECT 1 FROM expense.transactions
    WHERE title = 'Grocery shopping'
      AND type = 'expense'
      AND category = 'Food & Dining'
);

INSERT INTO expense.transactions
(title, amount, type, category, transaction_date, notes)
SELECT
    'University transport', 2400.00, 'expense', 'Transport',
    DATE '2026-11-05', 'Commute'
WHERE NOT EXISTS (
    SELECT 1 FROM expense.transactions
    WHERE title = 'University transport'
      AND type = 'expense'
      AND category = 'Transport'
);

INSERT INTO expense.transactions
(title, amount, type, category, transaction_date, notes)
SELECT
    'Online course', 3500.00, 'expense', 'Education',
    DATE '2026-11-08', 'Learning resources'
WHERE NOT EXISTS (
    SELECT 1 FROM expense.transactions
    WHERE title = 'Online course'
      AND type = 'expense'
      AND category = 'Education'
);

INSERT INTO expense.transactions
(title, amount, type, category, transaction_date, notes)
SELECT
    'Freelance website work', 12000.00, 'income', 'Freelance',
    DATE '2026-11-10', 'Project payment'
WHERE NOT EXISTS (
    SELECT 1 FROM expense.transactions
    WHERE title = 'Freelance website work'
      AND type = 'income'
      AND category = 'Freelance'
);
