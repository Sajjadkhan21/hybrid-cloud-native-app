
-- Library Management Database
-- Neon PostgreSQL

CREATE SCHEMA IF NOT EXISTS library;

-- Books table
CREATE TABLE IF NOT EXISTS library.books (
    id INTEGER GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    title VARCHAR(200) NOT NULL,
    author VARCHAR(150) NOT NULL,
    isbn VARCHAR(50),
    category VARCHAR(100),
    quantity INTEGER NOT NULL DEFAULT 1,
    issued INTEGER NOT NULL DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

-- Members table
CREATE TABLE IF NOT EXISTS library.members (
    id INTEGER GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    name VARCHAR(150) NOT NULL,
    email VARCHAR(150),
    phone VARCHAR(50),
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

-- Loans table
CREATE TABLE IF NOT EXISTS library.loans (
    id INTEGER GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    book_id INTEGER NOT NULL,
    member_id INTEGER NOT NULL,
    issued_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    due_date DATE NOT NULL,
    returned_at TIMESTAMP NULL,

    CONSTRAINT fk_library_book
        FOREIGN KEY (book_id)
        REFERENCES library.books(id),

    CONSTRAINT fk_library_member
        FOREIGN KEY (member_id)
        REFERENCES library.members(id)
);

-- Insert demo books only if they do not already exist
INSERT INTO library.books
    (title, author, isbn, category, quantity)
SELECT
    'Clean Code',
    'Robert C. Martin',
    '9780132350884',
    'Software',
    4
WHERE NOT EXISTS (
    SELECT 1 FROM library.books
    WHERE isbn = '9780132350884'
);

INSERT INTO library.books
    (title, author, isbn, category, quantity)
SELECT
    'The Pragmatic Programmer',
    'David Thomas',
    '9780135957059',
    'Software',
    3
WHERE NOT EXISTS (
    SELECT 1 FROM library.books
    WHERE isbn = '9780135957059'
);

INSERT INTO library.books
    (title, author, isbn, category, quantity)
SELECT
    'Introduction to Algorithms',
    'Thomas H. Cormen',
    '9780262046305',
    'Computer Science',
    2
WHERE NOT EXISTS (
    SELECT 1 FROM library.books
    WHERE isbn = '9780262046305'
);

-- Insert demo member only if it does not already exist
INSERT INTO library.members (name, email, phone)
SELECT
    'Demo Member',
    'demo@example.com',
    '03000000000'
WHERE NOT EXISTS (
    SELECT 1 FROM library.members
    WHERE email = 'demo@example.com'
);
