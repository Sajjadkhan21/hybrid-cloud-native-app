
<!doctype html>
<html>
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <title>Library Manager</title>
    <link rel="stylesheet" href="assets/style.css">
</head>
<body>

<main>
    <header>
        <div>
            <h1>Library Management</h1>
            <p>Manage books, members and borrowing</p>
        </div>
        <button onclick="bookForm()">+ Add Book</button>
    </header>

    <section class="stats">
        <div>Total Books <b id="total">0</b></div>
        <div>Available <b id="available">0</b></div>
        <div>Issued <b id="issued">0</b></div>
        <div>Members <b id="members">0</b></div>
    </section>

    <section class="card">
        <div class="bar">
            <h2>Book Catalog</h2>

            <input
                id="search"
                placeholder="Search title / author / ISBN"
                oninput="loadBooks()"
            >

            <select id="filter" onchange="loadBooks()">
                <option value="">All</option>
                <option value="available">Available</option>
                <option value="issued">Issued</option>
                <option value="archived">Archived</option>
            </select>
        </div>

        <table>
            <thead>
                <tr>
                    <th>Title</th>
                    <th>Author</th>
                    <th>ISBN</th>
                    <th>Quantity</th>
                    <th>Status</th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody id="rows"></tbody>
        </table>
    </section>

    <div class="grid">
        <section class="card">
            <div class="bar">
                <h2>Members</h2>
                <button class="alt" onclick="memberForm()">
                    + Add Member
                </button>
            </div>
            <div id="memberRows"></div>
        </section>

        <section class="card">
            <h2>Recent Loans</h2>
            <div id="loanRows"></div>
        </section>
    </div>
</main>

<dialog id="dlg">
    <form id="form" method="dialog">
        <h2 id="formTitle">Add</h2>
        <div id="formFields"></div>

        <div class="buttons">
            <button
                type="button"
                class="alt"
                onclick="dlg.close()"
            >Cancel</button>

            <button type="submit">Save</button>
        </div>
    </form>
</dialog>

<div id="toast"></div>

<script src="assets/app.js"></script>
</body>
</html>
