<?php
require 'config.php';

$id = (int)($_GET['id'] ?? $_POST['id'] ?? 0);

$stmt = $pdo->prepare("SELECT * FROM students WHERE id = ?");
$stmt->execute([$id]);
$student = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$student) {
    header('Location: index.php');
    exit;
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $student['roll_no']   = trim($_POST['roll_no']);
    $student['full_name'] = trim($_POST['full_name']);
    $student['email']     = trim($_POST['email']);
    $student['course']    = trim($_POST['course']);

    try {
        $upd = $pdo->prepare("UPDATE students SET roll_no = ?, full_name = ?, email = ?, course = ? WHERE id = ?");
        $upd->execute([
            $student['roll_no'],
            $student['full_name'],
            $student['email'],
            $student['course'],
            $id
        ]);
        header('Location: index.php');
        exit;
    } catch (PDOException $e) {
        if ($e->getCode() === '23505') {
            $error = 'Roll No ' . $student['roll_no'] . ' is already assigned to another student.';
        } else {
            $error = 'Something went wrong. Please try again.';
        }
    }
}
?>
<!DOCTYPE html>
<html>
<body style="font-family:sans-serif;max-width:500px;margin:30px auto">
<h2>Edit Student</h2>

<?php if ($error): ?>
  <p style="background:#fdecea;color:#b71c1c;padding:10px;border-radius:4px"><?= h($error) ?></p>
<?php endif; ?>

<form method="post">
  <input type="hidden" name="id" value="<?= (int)$student['id'] ?>">
  Roll No<br><input name="roll_no" value="<?= h($student['roll_no']) ?>" required><br><br>
  Full Name<br><input name="full_name" value="<?= h($student['full_name']) ?>" required><br><br>
  Email<br><input name="email" type="email" value="<?= h($student['email']) ?>"><br><br>
  Course<br><input name="course" value="<?= h($student['course']) ?>"><br><br>
  <button>Update</button> <a href="index.php">Cancel</a>
</form>
</body>
</html>
