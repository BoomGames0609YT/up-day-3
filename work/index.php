<?php
// трейт добавляет дату создания любому классу
trait Timestamable {
    public $createdAt;

    public function initTimestamp() {
        $this->createdAt = date("d.m.Y H:i");
    }
}

// интерфейс для всего что можно нарисовать на странице
interface Renderable {
    public function render();
}

// обычный пользователь
class User {
    public $name;

    public function __construct($name) {
        if (trim($name) !== "") {
            $this->name = trim($name);
        } else {
            $this->name = "Гость";
        }
    }

    public function getRole() {
        return "Автор";
    }

    public function canDelete() {
        return false;
    }
}

// админ наследует от юзера но может удалять посты
class Admin extends User {
    public function getRole() {
        return "Администратор";
    }

    public function canDelete() {
        return true;
    }
}

// комментарий к посту
class Comment implements Renderable {
    use Timestamable;

    public $author;
    public $text;

    public function __construct($author, $text) {
        $this->author = $author;
        $this->text = $text;
        $this->initTimestamp();
    }

    public function render() {
        $a = htmlspecialchars($this->author);
        $t = nl2br(htmlspecialchars($this->text));
        $html = "<div class='comment'>";
        $html .= "<b>$a</b>: " . $t;
        $html .= "<small> ({$this->createdAt})</small>";
        $html .= "</div>";
        return $html;
    }
}

// пост с композицией — внутри массив комментариев
class Post implements Renderable {
    use Timestamable;

    public $id;
    public $author;
    public $title;
    public $text;
    public $likes = 0;
    private $comments = [];

    public function __construct($id, $author, $title, $text) {
        $this->id = $id;
        $this->author = $author;
        $this->title = $title;
        $this->text = $text;
        $this->initTimestamp();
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

    // лайк просто увеличивает счётчик
    public function like() {
        $this->likes++;
    }

    // полный рендер для страницы одного поста
    public function renderFull() {
        $t = htmlspecialchars($this->title);
        $a = htmlspecialchars($this->author);
        $x = nl2br(htmlspecialchars($this->text));
        $html = "<div class='post'>";
        $html .= "<h2>$t</h2>";
        $html .= "<small>$a • {$this->createdAt}</small>";
        $html .= "<p>$x</p>";
        $html .= "<p>❤ Лайков: {$this->likes} <a href='?like={$this->id}'>Лайкнуть</a></p>";
        // комментарии
        foreach ($this->comments as $c) {
            $html .= $c->render();
        }
        $html .= "</div>";
        return $html;
    }

    // рендер анонса для списка — только первые 120 символов
    public function render() {
        $t = htmlspecialchars($this->title);
        $a = htmlspecialchars($this->author);
        $preview = mb_substr($this->text, 0, 120);
        $preview = htmlspecialchars($preview);
        if (mb_strlen($this->text) > 120) {
            $preview .= "...";
        }
        $html = "<div class='post'>";
        $html .= "<h2><a href='?post={$this->id}'>$t</a></h2>";
        $html .= "<small>$a • {$this->createdAt} | ❤ {$this->likes} | 💬 {$this->commentsCount()}</small>";
        $html .= "<p>$preview</p>";
        $html .= "<a href='?post={$this->id}'>Читать далее</a>";
        $html .= "</div>";
        return $html;
    }
}

// менеджер блога
class Blog {
    private $posts = [];
    private $file = "blog.json";

    // новый пост в начало списка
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
            $this->posts,
            fn($p) => $p->id !== $id
        ));
    }

    public function save() {
        $data = [];
        foreach ($this->posts as $p) {
            $comments = [];
            foreach ($p->getComments() as $c) {
                $comments[] = array(
                    "author" => $c->author,
                    "text" => $c->text,
                    "createdAt" => $c->createdAt
                );
            }
            $data[] = array(
                "id" => $p->id,
                "author" => $p->author,
                "title" => $p->title,
                "text" => $p->text,
                "likes" => $p->likes,
                "createdAt" => $p->createdAt,
                "comments" => $comments
            );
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
            $p->likes = $a["likes"] ?? 0;
            foreach ($a["comments"] ?? [] as $ca) {
                $c = new Comment($ca["author"], $ca["text"]);
                $c->createdAt = $ca["createdAt"];
                $p->addComment($c);
            }
            $this->posts[] = $p;
        }
    }
}

// ===== обработчики =====
$blog = new Blog();
$blog->load();

// выбор роли через адресную строку
$user = (isset($_GET["role"]) && $_GET["role"] === "admin")
    ? new Admin("Админ")
    : new User("Автор");

// лайк поста
if (isset($_GET["like"])) {
    $post = $blog->findPost((int)$_GET["like"]);
    if ($post) {
        $post->like();
        $blog->save();
    }
    header("Location: index.php");
    exit;
}

// новый пост
if (isset($_POST["title"], $_POST["text"])) {
    if (trim($_POST["title"]) !== "" && trim($_POST["text"]) !== "") {
        $authorName = trim($_POST["author_name"] ?? "");
        $author = new User($authorName);
        $blog->addPost(new Post(
            $blog->nextId(),
            $author->name,
            trim($_POST["title"]),
            trim($_POST["text"])
        ));
        $blog->save();
        header("Location: index.php");
        exit;
    }
}

// новый комментарий
if (isset($_POST["comment_text"], $_POST["post_id"])) {
    $post = $blog->findPost((int)$_POST["post_id"]);
    if ($post && trim($_POST["comment_text"]) !== "") {
        $authorName = trim($_POST["author_name"] ?? "");
        $author = new User($authorName);
        $post->addComment(new Comment($author->name, trim($_POST["comment_text"])));
        $blog->save();
    }
    header("Location: index.php");
    exit;
}

// удаление поста только админом
if (isset($_GET["delete"]) && $user->canDelete()) {
    $blog->removePost((int)$_GET["delete"]);
    $blog->save();
    header("Location: index.php?role=admin");
    exit;
}

// смотрим один пост или весь список
$viewPostId = isset($_GET["post"]) ? (int)$_GET["post"] : null;
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <title>Мини-блог</title>
    <style>
        body { font-family: sans-serif; max-width: 700px; margin: 40px auto; padding: 0 20px; }
        .post { border: 1px solid #ddd; border-radius: 8px; padding: 12px; margin: 10px 0; }
        .comment { background: #f6f0e7; border-radius: 6px; padding: 8px; margin: 6px 0; }
        form { background: #fbee60; padding: 12px; border-radius: 8px; margin: 10px 0; }
        textarea, input[type=text] { width: 95%; margin: 4px 0; }
        a { color: #047857; text-decoration: none; margin-right: 10px; }
    </style>
</head>
<body>
    <h1>Мини-блог</h1>

    <p>Вы вошли как: <b><?= $user->name ?></b> (<?= $user->getRole() ?>)
        | <a href="?role=admin">войти как админ</a>
        | <a href="?">войти как автор</a>
    </p>

    <?php if ($viewPostId): ?>
        <?php
        $post = $blog->findPost($viewPostId);
        if ($post):
            echo $post->renderFull();
            // кнопка удаления для админа
            if ($user->canDelete()):
        ?>
            <a href="?delete=<?= $post->id ?>&role=admin">Удалить пост</a>
        <?php endif; ?>

        <!-- форма комментария к одному посту -->
        <form method="post">
            <b>Оставить комментарий:</b><br>
            <input type="text" name="author_name" placeholder="Ваше имя">
            <input type="hidden" name="post_id" value="<?= $post->id ?>">
            <textarea name="comment_text" rows="3" placeholder="Текст комментария"></textarea>
            <button>Отправить</button>
        </form>

        <a href="index.php">← Вернуться к списку</a>
        <?php else: ?>
            <p>Пост не найден.</p>
            <a href="index.php">← Вернуться к списку</a>
        <?php endif; ?>

    <?php else: ?>
        <!-- форма нового поста -->
        <form method="post">
            <b>Новый пост:</b><br>
            <input type="text" name="author_name" placeholder="Ваше имя">
            <input type="text" name="title" placeholder="Заголовок" required>
            <textarea name="text" rows="3" placeholder="Текст поста" required></textarea>
            <button>Опубликовать</button>
        </form>

        <?php foreach ($blog->all() as $post): ?>
            <?= $post->render() ?>
            <?php if ($user->canDelete()): ?>
                <a href="?delete=<?= $post->id ?>&role=admin">Удалить</a>
            <?php endif; ?>
        <?php endforeach; ?>
    <?php endif; ?>
</body>
</html>