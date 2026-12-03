<?php
trait Timestampable {
    public $createdAt;

    public function initTimestamp() {
        $this->createdAt = date("d.m.Y H:i");
    }
}

interface Renderable {
    public function render();
}

class User {
    public $name;

    public function __construct($name) {
        $this->name = trim($name) !== "" ? trim($name) : "Гость";
    }

    public function getRole()   { return "Автор"; }
    public function canDelete() { return false; }
}

class Admin extends User {
    public function getRole()   { return "Администратор"; }
    public function canDelete() { return true; }
}

class Comment implements Renderable {
    use Timestampable;

    public $author;
    public $text;

    public function __construct($author, $text) {
        $this->author = $author;
        $this->text   = $text;
        $this->initTimestamp();
    }

    public function render() {
        $a = htmlspecialchars($this->author);
        $t = nl2br(htmlspecialchars($this->text));
        return "<div class='comment'><b>$a</b> "
                . "<small>({$this->createdAt})</small><br>$t</div>";
    }
}

class Post implements Renderable {
    use Timestampable;

    public $id;
    public $author;
    public $title;
    public $text;
    public $likes = 0;
    private $comments = [];

    public function __construct($id, $author, $title, $text) {
        $this->id     = $id;
        $this->author = $author;
        $this->title  = $title;
        $this->text   = $text;
        $this->initTimestamp();
    }

    public function like() {
        $this->likes++;
    }
    public function addComment(Comment $c) {
        $this->comments[] = $c;
    }
    public function getComments() {
        return $this->comments;
    }
    public function commentsCount() {
        return count($this->comments);
    }

    public function render($full = false, $query = "") {
        $t   = htmlspecialchars($this->title);
        $a   = htmlspecialchars($this->author);
        $url = "?" . $query . "post=" . $this->id;

        $html = "<div class='post'>";
        $html .= $full ? "<h2>$t</h2>" : "<h2><a href='$url'>$t</a></h2>";
        $html .= "<small>$a • {$this->createdAt} • "
                . "комментариев: {$this->commentsCount()}</small>";

        if ($full || mb_strlen($this->text, "UTF-8") <= 120) {
            $html .= "<p>" . nl2br(htmlspecialchars($this->text)) . "</p>";
        } else {
            $cut = mb_substr($this->text, 0, 120, "UTF-8");
            $html .= "<p>" . nl2br(htmlspecialchars($cut))
                    . "… <a href='$url'>Читать далее</a></p>";
        }

        $likeUrl = "?" . $query . ($full ? "post={$this->id}&" : "")
                . "like={$this->id}";
        $html .= "<p><a class='like' href='$likeUrl'>❤ {$this->likes}</a></p>";

        return $html . "</div>";
    }
}

class Blog {
    private $posts = [];
    private $file = "blog.json";

    public function addPost(Post $p) {
        array_unshift($this->posts, $p);
    }
    public function all() {
        return $this->posts;
    }

    public function nextId() {
        $max = 0;
        foreach ($this->posts as $p) {
            if ($p->id > $max) $max = $p->id;
        }
        return $max + 1;
    }

    public function findPost($id) {
        foreach ($this->posts as $p) {
            if ($p->id === $id) return $p;
        }
        return null;
    }

    public function removePost($id) {
        $this->posts = array_values(array_filter(
                $this->posts, fn($p) => $p->id !== $id
        ));
    }

    public function save() {
        $data = [];
        foreach ($this->posts as $p) {
            $comments = [];
            foreach ($p->getComments() as $c) {
                $comments[] = ["author" => $c->author, "text" => $c->text,
                        "createdAt" => $c->createdAt];
            }
            $data[] = ["id" => $p->id, "author" => $p->author,
                    "title" => $p->title, "text" => $p->text,
                    "createdAt" => $p->createdAt,
                    "likes" => $p->likes,
                    "comments" => $comments];
        }
        file_put_contents($this->file,
                json_encode($data, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
    }

    public function load() {
        if (!file_exists($this->file)) return;
        $data = json_decode(file_get_contents($this->file), true);
        foreach ($data ?? [] as $a) {
            $p = new Post($a["id"], $a["author"], $a["title"], $a["text"]);
            $p->createdAt = $a["createdAt"];
            $p->likes = (int)($a["likes"] ?? 0);
            foreach ($a["comments"] ?? [] as $ca) {
                $c = new Comment($ca["author"], $ca["text"]);
                $c->createdAt = $ca["createdAt"];
                $p->addComment($c);
            }
            $this->posts[] = $p;
        }
    }
}

$blog = new Blog();
$blog->load();

$isAdmin   = ($_GET["role"] ?? "") === "admin";
$user      = $isAdmin ? new Admin($_POST["name"] ?? "Админ")
        : new User($_POST["name"] ?? "Автор");
$roleQuery = $isAdmin ? "role=admin&" : "";
$listUrl   = $isAdmin ? "?role=admin" : "?";

// Определяем текущий файл для правильных редиректов
$currentUrl = $_SERVER['PHP_SELF'];

if (isset($_POST["title"], $_POST["text"])) {
    if (trim($_POST["title"]) !== "" && trim($_POST["text"]) !== "") {
        $blog->addPost(new Post($blog->nextId(), $user->name,
                trim($_POST["title"]), trim($_POST["text"])));
        $blog->save();
    }
    header("Location: " . $currentUrl . ($isAdmin ? "?role=admin" : "")); exit;
}

if (isset($_POST["comment_text"], $_POST["post_id"])) {
    $post = $blog->findPost((int)$_POST["post_id"]);
    if ($post && trim($_POST["comment_text"]) !== "") {
        $post->addComment(new Comment($user->name, trim($_POST["comment_text"])));
        $blog->save();
    }
    header("Location: " . $currentUrl . "?" . $roleQuery . "post=" . (int)$_POST["post_id"]); exit;
}

if (isset($_GET["like"])) {
    $post = $blog->findPost((int)$_GET["like"]);
    if ($post) {
        $post->like(); $blog->save();
    }
    $back = $currentUrl . "?" . $roleQuery;
    if (isset($_GET["post"])) $back .= "post=" . (int)$_GET["post"];
    header("Location: $back"); exit;
}

if (isset($_GET["delete"]) && $user->canDelete()) {
    $blog->removePost((int)$_GET["delete"]);
    $blog->save();
    header("Location: " . $currentUrl . "?role=admin"); exit;
}

$single      = false;
$notFound    = false;
$postsToShow = $blog->all();

if (isset($_GET["post"])) {
    $opened = $blog->findPost((int)$_GET["post"]);
    if ($opened) {
        $postsToShow = [$opened]; $single = true;
    } else {
        $notFound = true;
    }
}
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport"
          content="width=device-width, user-scalable=no, initial-scale=1.0, maximum-scale=1.0, minimum-scale=1.0">
    <meta http-equiv="X-UA-Compatible" content="ie=edge">
    <title>Мини-блог</title>
    <style>
        body {
            font-family: sans-serif;
            max-width: 700px;
            margin: 30px auto;
        }
        .post {
            border: 1px solid #ddd;
            border-radius: 10px;
            padding: 12px 18px;
            margin: 14px 0;
        }
        .comment {
            background: #f6f0e7;
            border-radius: 8px;
            padding: 8px 12px;
            margin: 6px 0;
        }
        form {
            background: #fbeee0;
            padding: 12px;
            border-radius: 8px;
            margin: 10px 0;
        }
        textarea, input[type=text] {
            width: 95%;
            margin: 4px 0;
        }
        a {
            color: #b3541e;
        }
        .like {
            text-decoration: none;
            font-weight: bold;
        }
    </style>
</head>
<body>
<h1>Мини-блог</h1>
<p>Вы вошли как: <b><?= htmlspecialchars($user->name) ?></b> (<?= $user->getRole() ?>)
    | <a href="?role=admin">войти как админ</a>
    | <a href="<?= $currentUrl ?>">войти как автор</a></p> <!-- Исправлена ссылка на автора -->

<?php if ($notFound): ?><p>Пост не найден.</p><?php endif; ?>

<?php if ($single): ?>
    <p><a href="<?= $listUrl ?>">← Ко всем постам</a></p>
<?php else: ?>
    <form method="post">
        <b>Новый пост</b><br>
        <input type="text" name="name" placeholder="Ваше имя"><br>
        <input type="text" name="title" placeholder="Заголовок" required><br>
        <textarea name="text" rows="3" placeholder="Текст поста" required></textarea><br>
        <button>Опубликовать</button>
    </form>
<?php endif; ?>

<?php foreach ($postsToShow as $post): ?>
    <?= $post->render($single, $roleQuery) ?>

    <?php if ($user->canDelete()): ?>
        <a href="?<?= $roleQuery ?>delete=<?= $post->id ?>">🗑 Удалить пост</a>
    <?php endif; ?>

    <?php if ($single): ?>
        <?php foreach ($post->getComments() as $c): ?>
            <?= $c->render() ?>
        <?php endforeach; ?>

        <form method="post">
            <input type="hidden" name="post_id" value="<?= $post->id ?>">
            <input type="text" name="name" placeholder="Ваше имя"><br>
            <input type="text" name="comment_text" placeholder="Ваш комментарий..." required>
            <button>Отправить</button>
        </form>
    <?php endif; ?>
<?php endforeach; ?>
</body>
</html>