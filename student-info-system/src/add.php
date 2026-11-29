<?php
require 'config.php';

$error = '';
$roll_no = $full_name = $email = $course = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $roll_no   = trim($_POST['roll_no']);
    $full_name = trim($_POST['full_name']);
    $email     = trim($_POST['email']);
    $course    = trim($_POST['course']);

    try {
        $stmt = $pdo->prepare("INSERT INTO students (roll_no, full_name, email, course) VALUES (?,?,?,?)");
        $stmt->execute([$roll_no, $full_name, $email, $course]);
        header('Location: index.php');
        exit;
    } catch (PDOException $e) {
        if ($e->getCode() === '23505') {
            $error = 'Roll No ' . $roll_no . ' is already assigned to another student.';
        } else {
            $error = 'Something went wrong. Please try again.';
        }
    }
}
?>
<!DOCTYPE html>
<html>
<body style="font-family:sans-serif;max-width:500px;margin:30px auto">
<h2>Add Student</h2>

<?php if ($error): ?>
  <p style="background:#fdecea;color:#b71c1c;padding:10px;border-radius:4px"><?= h($error) ?></p>
<?php endif; ?>

<form method="post">
  Roll No<br><input name="roll_no" value="<?= h($roll_no) ?>" required><br><br>
  Full Name<br><input name="full_name" value="<?= h($full_name) ?>" required><br><br>
  Email<br><input name="email" type="email" value="<?= h($email) ?>"><br><br>
  Course<br><input name="course" value="<?= h($course) ?>"><br><br>
  <button>Save</button> <a href="index.php">Cancel</a>
</form>
</body>
</html>
