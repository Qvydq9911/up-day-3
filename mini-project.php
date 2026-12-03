<?php
class Task {
    public $id;
    public $title;
    public $done = false;
    public $priority = "normal";
    public $created = "";

    public function __construct($id, $title, $priority = "normal") {
        $this->id       = $id;
        $this->title    = $title;
        $this->priority = $priority;
        $this->created  = date("d.m.Y H:i");
    }

    public function toggle() {
        $this->done = !$this->done;
    }

    public function toArray() {
        return [
                "id"       => $this->id,
                "title"    => $this->title,
                "done"     => $this->done,
                "priority" => $this->priority,
                "created"  => $this->created,
        ];
    }

    public static function fromArray($a) {
        $task = new Task($a["id"], $a["title"], $a["priority"] ?? "normal");
        $task->done    = $a["done"];
        $task->created = $a["created"] ?? "";
        return $task;
    }
}

class TaskList {
    private $tasks = [];
    private $file = "tasks.json";

    public function add(Task $t) {
        $this->tasks[] = $t;
    }

    public function all() {
        return $this->tasks;
    }

    public function nextId() {
        $max = 0;
        foreach ($this->tasks as $t) {
            if ($t->id > $max) $max = $t->id;
        }
        return $max + 1;
    }

    public function find($id) {
        foreach ($this->tasks as $t) {
            if ($t->id === $id) return $t;
        }
        return null;
    }

    public function remove($id) {
        $this->tasks = array_values(array_filter(
                $this->tasks,
                fn($t) => $t->id !== $id
        ));
    }

    public function save() {
        $data = [];
        foreach ($this->tasks as $t) {
            $data[] = $t->toArray();
        }
        file_put_contents(
                $this->file,
                json_encode($data, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT)
        );
    }

    public function load() {
        if (!file_exists($this->file)) return;
        $data = json_decode(file_get_contents($this->file), true);
        foreach ($data ?? [] as $a) {
            $this->tasks[] = Task::fromArray($a);
        }
    }

    public function countDone() {
        return count(array_filter($this->tasks, fn($t) => $t->done));
    }

    public function filter($mode) {
        if ($mode === "active") {
            return array_values(array_filter($this->tasks, fn($t) => !$t->done));
        }
        if ($mode === "done") {
            return array_values(array_filter($this->tasks, fn($t) => $t->done));
        }
        return $this->tasks;
    }

    public function sorted(array $tasks) {
        usort($tasks, function ($a, $b) {
            if ($a->done !== $b->done) {
                return $a->done <=> $b->done;
            }
            $ra = $a->priority === "important" ? 1 : 0;
            $rb = $b->priority === "important" ? 1 : 0;
            return ($rb <=> $ra) ?: ($a->id <=> $b->id);
        });
        return $tasks;
    }
}

$list = new TaskList();
$list->load();

$mode = $_GET["filter"] ?? "all";
if (!in_array($mode, ["all", "active", "done"], true)) $mode = "all";

$back = strtok($_SERVER["REQUEST_URI"], "?") . "?filter=" . $mode;

if (isset($_POST["title"]) && trim($_POST["title"]) !== "") {
    $priority = ($_POST["priority"] ?? "normal") === "important" ? "important" : "normal";
    $list->add(new Task($list->nextId(), trim($_POST["title"]), $priority));
    $list->save();
    header("Location: " . $back);
    exit;
}

if (isset($_GET["toggle"])) {
    $task = $list->find((int)$_GET["toggle"]);
    if ($task) {
        $task->toggle();
        $list->save();
    }
    header("Location: " . $back);
    exit;
}

if (isset($_GET["delete"])) {
    $list->remove((int)$_GET["delete"]);
    $list->save();
    header("Location: " . $back);
    exit;
}

$shown = $list->sorted($list->filter($mode));
$total = count($list->all());
$done  = $list->countDone();
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Мой список задач</title>
    <style>
        body {
            font-family: sans-serif;
            max-width: 600px;
            margin: 30px auto;
        }
        .done {
            text-decoration: line-through;
            color: gray;
        }
        li {
            margin: 6px 0;
        }
        a {
            color: #047857;
            text-decoration: none;
            margin-left: 8px;
        }
        .stats {
            color: #555;
        }
        .filters a.current {
            font-weight: bold;
            text-decoration: underline;
        }
        .date {
            color: gray;
            font-size: 12px;
        }
    </style>
</head>
<body>
<h1>Мой список задач</h1>

<p class="stats">Всего задач: <?= $total ?>, выполнено: <?= $done ?>, осталось: <?= $total - $done ?></p>

<p class="filters">
    <a href="?filter=all"    class="<?= $mode === "all" ? "current" : "" ?>">Все</a>
    <a href="?filter=active" class="<?= $mode === "active" ? "current" : "" ?>">Активные</a>
    <a href="?filter=done"   class="<?= $mode === "done" ? "current" : "" ?>">Выполненные</a>
</p>

<form method="post">
    <input type="text" name="title" placeholder="Новая задача..." required>
    <select name="priority">
        <option value="normal">Обычная</option>
        <option value="important">Важная🔥</option>
    </select>
    <button type="submit">Добавить</button>
</form>

<ul>
    <?php foreach ($shown as $t): ?>
        <li class="<?= $t->done ? "done" : "" ?>">
            <?= $t->priority === "important" ? "🔥" : "" ?><?= htmlspecialchars($t->title) ?>
            <a href="?toggle=<?= $t->id ?>&filter=<?= $mode ?>">✓</a>
            <a href="?delete=<?= $t->id ?>&filter=<?= $mode ?>">✖</a>
            <?php if ($t->created): ?>
                <div class="date">Создана: <?= htmlspecialchars($t->created) ?></div>
            <?php endif; ?>
        </li>
    <?php endforeach; ?>
</ul>

<?php if ($total === 0): ?>
    <p>Пока задач нет. Добавьте первую!</p>
<?php elseif (count($shown) === 0): ?>
    <p>В этом фильтре задач нет.</p>
<?php endif; ?>
</body>
</html>