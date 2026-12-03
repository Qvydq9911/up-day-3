<?php
interface Renderable {
    public function render();
}
abstract class MediaItem {
    public $title;
    public $year;
    public $isBorrowed = false;
    public function __construct($title, $year) {
        $this->title = $title;
        $this->year  = (int)$year;
    }
    abstract public function getType();
    public function matches($query) {
        return $query === "" || mb_stripos($this->title, $query) !== false;
    }
    public function getAge() {
        return (int)date("Y") - $this->year;
    }
    public function toggleBorrow() {
        $this->isBorrowed = !$this->isBorrowed;
    }
    protected function cardClass() {
        return $this->isBorrowed ? "card-item borrowed" : "card-item";
    }
    protected function badge() {
        return $this->isBorrowed ? " <span class='badge'>на руках</span>" : "";
    }
    protected function actions($html) {
        return $html !== "" ? "<div class='card-actions'>$html</div>" : "";
    }
}

class Book extends MediaItem implements Renderable {
    public $author;

    public function __construct($title, $year, $author) {
        parent::__construct($title, $year);
        $this->author = $author;
    }
    public function getType() { return "Книга"; }

    public function matches($query) {
        return parent::matches($query)
                || mb_stripos($this->author, $query) !== false;
    }
    public function render($actionHtml = "") {
        $t = htmlspecialchars($this->title);
        $a = htmlspecialchars($this->author);
        return "<div class='{$this->cardClass()}'><b>📕 $t</b>{$this->badge()}<br>"
                . "{$this->getType()} • $a • {$this->year} г.<br>"
                . "<small>Возраст издания: {$this->getAge()} лет</small>"
                . $this->actions($actionHtml) . "</div>";
    }
}

class Magazine extends MediaItem implements Renderable {
    public $number;
    public function __construct($title, $year, $number) {
        parent::__construct($title, $year);
        $this->number = (int)$number;
    }
    public function getType() { return "Журнал"; }
    public function render($actionHtml = "") {
        $t = htmlspecialchars($this->title);
        return "<div class='{$this->cardClass()}'><b>📰 $t</b>{$this->badge()}<br>"
                . "{$this->getType()} • №{$this->number} • {$this->year} г.<br>"
                . "<small>Возраст издания: {$this->getAge()} лет</small>"
                . $this->actions($actionHtml) . "</div>";
    }
}

class Dvd extends MediaItem implements Renderable {
    public $duration;
    public function __construct($title, $year, $duration) {
        parent::__construct($title, $year);
        $this->duration = (int)$duration;
    }

    public function getType() { return "DVD"; }

    public function render($actionHtml = "") {
        $t = htmlspecialchars($this->title);
        return "<div class='{$this->cardClass()}'><b>🎬 $t</b>{$this->badge()}<br>"
                . "{$this->getType()} • {$this->duration} мин • {$this->year} г.<br>"
                . "<small>Возраст издания: {$this->getAge()} лет</small>"
                . $this->actions($actionHtml) . "</div>";
    }
}

class Library {
    private $items = [];
    private $file = "library.json";
    public function add(MediaItem $item) {
        $this->items[] = $item;
    }
    public function search($query) {
        $query = trim($query);
        $result = [];
        foreach ($this->items as $i => $item) {
            if ($item->matches($query)) $result[$i] = $item;
        }
        return $result;
    }
    public function count() { return count($this->items); }
    public function getByIndex($i) { return $this->items[$i] ?? null; }
    public function stats() {
        $s = ["books" => 0, "magazines" => 0, "dvds" => 0, "borrowed" => 0];
        foreach ($this->items as $item) {
            if ($item instanceof Book)         $s["books"]++;
            elseif ($item instanceof Magazine) $s["magazines"]++;
            elseif ($item instanceof Dvd)      $s["dvds"]++;
            if ($item->isBorrowed)             $s["borrowed"]++;
        }
        return $s;
    }
    public function sortByYear() {
        usort($this->items, function ($a, $b) { return $a->year <=> $b->year; });
    }
    public function save() {
        $data = [];
        foreach ($this->items as $item) $data[] = $this->itemToArray($item);
        file_put_contents($this->file,
                json_encode($data, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
    }
    public function load() {
        if (!file_exists($this->file)) return;
        $data = json_decode(file_get_contents($this->file), true);
        foreach ($data ?? [] as $a) {
            $item = null;
            if ($a["type"] === "book") {
                $item = new Book($a["title"], $a["year"], $a["author"]);
            } elseif ($a["type"] === "magazine") {
                $item = new Magazine($a["title"], $a["year"], $a["number"]);
            } elseif ($a["type"] === "dvd") {
                $item = new Dvd($a["title"], $a["year"], $a["duration"]);
            }
            if ($item !== null) {
                $item->isBorrowed = !empty($a["borrowed"]);
                $this->items[] = $item;
            }
        }
    }
    private function itemToArray(MediaItem $item) {
        $data = ["title" => $item->title, "year" => $item->year,
                "borrowed" => $item->isBorrowed];
        if ($item instanceof Book) {
            $data["type"] = "book";     $data["author"]   = $item->author;
        } elseif ($item instanceof Magazine) {
            $data["type"] = "magazine"; $data["number"]   = $item->number;
        } else {
            $data["type"] = "dvd";      $data["duration"] = $item->duration;
        }
        return $data;
    }
}
$lib = new Library();
$lib->load();

$self = basename($_SERVER["SCRIPT_NAME"]);

if (isset($_POST["title"], $_POST["year"], $_POST["kind"])) {
    $title = trim($_POST["title"]);
    $year  = (int)$_POST["year"];
    $kind  = $_POST["kind"];
    if ($title !== "" && $year > 1400 && $year <= (int)date("Y")
            && in_array($kind, ["book", "magazine", "dvd"], true)) {
        if ($kind === "book") {
            $lib->add(new Book($title, $year, trim($_POST["author"] ?? "")));
        } elseif ($kind === "magazine") {
            $lib->add(new Magazine($title, $year, (int)($_POST["number"] ?? 0)));
        } else {                                        // ★1: обработка DVD
            $lib->add(new Dvd($title, $year, (int)($_POST["duration"] ?? 0)));
        }
        $lib->save();
        header("Location: " . $self);   // PRG: защита от повторной отправки формы
        exit;
    }
}
$sort = $_GET["sort"] ?? "";
if ($sort === "year") $lib->sortByYear();

if (isset($_GET["borrow"])) {
    $item = $lib->getByIndex((int)$_GET["borrow"]);
    if ($item !== null) {
        $item->toggleBorrow();
        $lib->save();
    }
    $back = [];
    if (($_GET["q"] ?? "") !== "") $back["q"] = $_GET["q"];
    if ($sort === "year")          $back["sort"] = "year";
    header("Location: " . $self . ($back ? "?" . http_build_query($back) : ""));
    exit;
}
$query = (string)($_GET["q"] ?? "");
$found = $lib->search($query);
$stats = $lib->stats();                  // ★3
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Библиотека</title>
    <style>
        body {
            font-family: sans-serif;
            max-width: 700px;
            margin: 30px auto;
        }
        .card-item {
            border: 1px solid #ccc;
            border-radius: 8px;
            padding: 10px 14px;
            margin: 8px 0;
        }
        .card-item.borrowed {
            background: #ececec;
            color: #888;
            border-color: #ddd;
        }
        .badge {
            background: #999;
            color: #fff;
            font-size: 11px;
            padding: 2px 7px;
            border-radius: 6px;
            vertical-align: middle;
        }
        .card-actions {
            margin-top: 6px;
        }
        form {
            margin: 14px 0;
            padding: 12px;
            background: #eef2fb;
            border-radius: 8px;
        }
        .stats {
            color: #444;
        }
        .empty {
            color: #777;
        }
    </style>
</head>
<body>
<h1>Электронная библиотека</h1>
<p class="stats">📕 Книг: <b><?= $stats["books"] ?></b> •
    📰 Журналов: <b><?= $stats["magazines"] ?></b> •
    🎬 DVD: <b><?= $stats["dvds"] ?></b> •
    На руках: <b><?= $stats["borrowed"] ?></b>
</p>

<p>
    <?php if ($sort === "year"): ?>
        <a href="<?= htmlspecialchars($self) ?><?= $query !== "" ? "?" . http_build_query(["q" => $query]) : "" ?>">⇅ Обычный порядок</a>
    <?php else: ?>
        <a href="<?= htmlspecialchars($self) ?>?<?= http_build_query($query !== "" ? ["sort" => "year", "q" => $query] : ["sort" => "year"]) ?>">⇅ Сортировать по году</a>
    <?php endif; ?>
</p>

<form method="get">
    <input type="text" name="q" placeholder="Поиск по названию или автору..."
           value="<?= htmlspecialchars($query) ?>">
    <?php if ($sort === "year"): ?><input type="hidden" name="sort" value="year"><?php endif; ?>
    <button>Найти</button>
</form>

<form method="post">
    <b>Добавить издание:</b><br>
    <select name="kind">
        <option value="book">Книга</option>
        <option value="magazine">Журнал</option>
        <option value="dvd">DVD</option>
    </select>
    <input type="text" name="title" placeholder="Название" required>
    <input type="number" name="year" placeholder="Год" min="1401" max="<?= date("Y") ?>" required>
    <input type="text" name="author" placeholder="Автор (для книги)">
    <input type="number" name="number" placeholder="Номер (для журнала)" min="1">
    <input type="number" name="duration" placeholder="Длительность, мин (для DVD)" min="1">
    <button>Добавить</button>
</form>

<p>Найдено изданий: <b><?= count($found) ?></b>
    (всего в библиотеке: <?= $lib->count() ?>)
</p>

<?php foreach ($found as $i => $item): ?>
    <?php

    $params = ["borrow" => $i];
    if ($query !== "")    $params["q"] = $query;
    if ($sort === "year") $params["sort"] = "year";
    $url   = htmlspecialchars($self . "?" . http_build_query($params), ENT_QUOTES);
    $label = $item->isBorrowed ? "↩ Вернуть" : "📤 Выдать";
    $link  = "<a class='borrow-link' href='$url'>$label</a>";
    ?>
    <?= $item->render($link) ?>
<?php endforeach; ?>

<?php if (!$found): ?>
    <p class="empty">Ничего не найдено<?= $query !== "" ? " по запросу «" . htmlspecialchars($query) . "»" : "" ?>.</p>
<?php endif; ?>
</body>
</html>