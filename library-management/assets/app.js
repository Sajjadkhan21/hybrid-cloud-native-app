
const $ = s => document.querySelector(s);

const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({
    '&': '&amp;',
    '<': '&lt;',
    '>': '&gt;',
    '"': '&quot;',
    "'": '&#39;'
}[c]));

async function api(path, opt = {}) {
    const response = await fetch('api/' + path, opt);
    const data = await response.json();

    if (!response.ok) {
        throw Error(data.error || 'Request error');
    }

    return data;
}

function toast(message) {
    $('#toast').textContent = message;
    $('#toast').classList.add('show');

    setTimeout(() => {
        $('#toast').classList.remove('show');
    }, 2500);
}

// LOAD BOOKS
async function loadBooks() {
    try {
        const status = $('#filter').value;

        const books = await api(
            'books.php?q=' +
            encodeURIComponent($('#search').value) +
            '&status=' + encodeURIComponent(status)
        );

        const archived = status === 'archived';

        $('#rows').innerHTML = books.map(book => `
            <tr>
                <td>
                    ${esc(book.title)}
                    <small>${esc(book.category)}</small>
                </td>
                <td>${esc(book.author)}</td>
                <td>${esc(book.isbn)}</td>
                <td>${book.available}/${book.quantity}</td>
                <td>
                    ${archived
                        ? 'Archived'
                        : (book.available > 0 ? 'Available' : 'Issued')
                    }
                </td>
                <td>
                    ${archived ? `
                        <button class="alt"
                            onclick="restoreBook(${book.id})">
                            Restore
                        </button>
                    ` : `
                        <button class="alt"
                            onclick='editBook(${JSON.stringify(book)})'>
                            Edit
                        </button>

                        <button class="alt"
                            onclick="issueBook(${book.id})"
                            ${book.available < 1 ? 'disabled' : ''}>
                            Issue
                        </button>

                        <button class="warn"
                            onclick="deleteBook(${book.id})">
                            Delete
                        </button>
                    `}
                </td>
            </tr>
        `).join('') || '<tr><td colspan="6">No books found</td></tr>';

        // Dashboard statistics exclude archived books
        const allBooks = await api('books.php');

        $('#total').textContent =
            allBooks.reduce(
                (total, book) => total + Number(book.quantity),
                0
            );

        $('#available').textContent =
            allBooks.reduce(
                (total, book) => total + Number(book.available),
                0
            );

        $('#issued').textContent =
            allBooks.reduce(
                (total, book) => total + Number(book.issued),
                0
            );

    } catch (error) {
        toast(error.message);
    }
}

// LOAD MEMBERS
async function loadMembers() {
    try {
        const members = await api('members.php');

        $('#members').textContent = members.length;

        $('#memberRows').innerHTML = members.map(member => `
            <p class="item">
                <b>${esc(member.name)}</b>
                <small>${esc(member.email || member.phone || '')}</small>
            </p>
        `).join('') || 'No members';

    } catch (error) {
        toast(error.message);
    }
}

// LOAD LOANS
async function loadLoans() {
    try {
        const loans = await api('loans.php');

        $('#loanRows').innerHTML = loans.map(loan => `
            <div class="item">
                <span>
                    <b>${esc(loan.book)}</b>
                    <small>
                        ${esc(loan.member)} · due ${esc(loan.due_date)}
                    </small>
                </span>

                ${loan.returned_at
                    ? 'Returned'
                    : `<button class="alt"
                        onclick="returnLoan(${loan.id})">
                        Return
                    </button>`
                }
            </div>
        `).join('') || 'No loans yet';

    } catch (error) {
        toast(error.message);
    }
}

// REFRESH ALL SECTIONS
function refresh() {
    loadBooks();
    loadMembers();
    loadLoans();
}

// BOOK FORM
let formType = 'book';

function bookForm(book = {}) {
    formType = 'book';

    $('#formTitle').textContent =
        book.id ? 'Edit Book' : 'Add Book';

    $('#formFields').innerHTML = `
        <input type="hidden" name="id" value="${book.id || ''}">

        <label>
            Title
            <input name="title" required value="${esc(book.title || '')}">
        </label>

        <label>
            Author
            <input name="author" required value="${esc(book.author || '')}">
        </label>

        <label>
            ISBN
            <input name="isbn" value="${esc(book.isbn || '')}">
        </label>

        <label>
            Category
            <input name="category" value="${esc(book.category || '')}">
        </label>

        <label>
            Quantity
            <input name="quantity" type="number" min="1"
                required value="${book.quantity || 1}">
        </label>
    `;

    $('#dlg').showModal();
}

function editBook(book) {
    bookForm(book);
}

// MEMBER FORM
function memberForm() {
    formType = 'member';

    $('#formTitle').textContent = 'Add Member';

    $('#formFields').innerHTML = `
        <label>
            Name
            <input name="name" required>
        </label>

        <label>
            Email
            <input name="email" type="email">
        </label>

        <label>
            Phone
            <input name="phone">
        </label>
    `;

    $('#dlg').showModal();
}

// SAVE BOOK OR MEMBER
$('#form').onsubmit = async event => {
    event.preventDefault();

    const data = Object.fromEntries(new FormData(event.target));

    try {
        if (formType === 'book') {
            const method = data.id ? 'PUT' : 'POST';

            await api('books.php', {
                method,
                headers: {
                    'Content-Type': 'application/json'
                },
                body: JSON.stringify(data)
            });

        } else {
            await api('members.php', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json'
                },
                body: JSON.stringify(data)
            });
        }

        $('#dlg').close();
        refresh();
        toast('Saved successfully');

    } catch (error) {
        toast(error.message);
    }
};

// DELETE OR ARCHIVE BOOK
async function deleteBook(id) {
    if (!confirm('Delete or archive this book?')) return;

    try {
        const result = await api('books.php?id=' + id, {
            method: 'DELETE'
        });

        refresh();

        toast(
            result.action === 'archived'
                ? 'Book archived. You can restore it later.'
                : 'Book deleted.'
        );

    } catch (error) {
        toast(error.message);
    }
}

// RESTORE ARCHIVED BOOK
async function restoreBook(id) {
    if (!confirm('Restore this book to the catalog?')) return;

    try {
        await api('books.php?action=restore&id=' + id, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json'
            },
            body: JSON.stringify({})
        });

        $('#filter').value = '';
        refresh();

        toast('Book restored successfully.');

    } catch (error) {
        toast(error.message);
    }
}

// ISSUE BOOK
async function issueBook(id) {
    try {
        const members = await api('members.php');

        if (!members.length) {
            toast('Add a member first');
            return;
        }

        const member = prompt(
            'Enter member ID:\n' +
            members.map(m => m.id + ': ' + m.name).join('\n')
        );

        if (!member) return;

        const dueDate = prompt(
            'Due date YYYY-MM-DD',
            new Date(Date.now() + 14 * 86400000)
                .toISOString()
                .slice(0, 10)
        );

        if (!dueDate) return;

        await api('loans.php', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json'
            },
            body: JSON.stringify({
                action: 'issue',
                book_id: id,
                member_id: member,
                due_date: dueDate
            })
        });

        refresh();
        toast('Book issued successfully');

    } catch (error) {
        toast(error.message);
    }
}

// RETURN BOOK
async function returnLoan(id) {
    try {
        await api('loans.php', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json'
            },
            body: JSON.stringify({
                action: 'return',
                id: id
            })
        });

        refresh();
        toast('Book returned successfully');

    } catch (error) {
        toast(error.message);
    }
}

// INITIAL LOAD
refresh();
