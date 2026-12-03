<?php
// интерфейс для карточек кто умеет рисовать тот и подключает
interface Renderable {
    public function render();
}

// абстрактный класс это типа предок всех изданий
// создать объект напрямую нельзя зато общая логика одна на всех
abstract class MediaItem {
    public $title;
    public $year;
    public $isBorrowed = false;

    public function __construct($title, $year) {
        $this->title = $title;
        $this->year = (int)$year;
    }

    // каждый потомок обязан сказать кто он книга там или журнал
    abstract public function getType();

    // общий поиск ищет подстроку в названии без учёта регистра
    // если запрос пустой то подходит всё
    public function matches($query) {
        return $query === "" || mb_stripos($this->title, $query) !== false;
    }

    // возраст издания считаем от текущего года
    public function getAge() {
        return (int)date("Y") - $this->year;
    }

    // переключает статус на руках или нет
    public function toggleBorrow() {
        $this->isBorrowed = !$this->isBorrowed;
    }
}

// книга это наследник типа расширяем родителя
class Book extends MediaItem implements Renderable {
    public $author;

    public function __construct($title, $year, $author) {
        // сначала дергаем родительский конструктор чтобы он свои поля заполнил
        parent::__construct($title, $year);
        $this->author = $author;
    }

    public function getType() { return "Книга"; }

    // тут поиск расширяется сначала спрашиваем родителя про название
    // а потом ещё ищем по автору
    public function matches($query) {
        return parent::matches($query)
            || mb_stripos($this->author, $query) !== false;
    }

    public function render() {
        $t = htmlspecialchars($this->title);
        $a = htmlspecialchars($this->author);
        $status = "";
        if ($this->isBorrowed) {
            $status = " на руках";
        }
        $class = "card-item";
        if ($this->isBorrowed) {
            $class .= " borrowed";
        }
        return "<div class='$class'><b>$t</b> — $a • " . $this->getType()
            . " <small>Возраст: " . $this->getAge() . " лет$status</small></div>";
    }
}

// журнал тоже наследник но там номер выпуска вместо автора
class Magazine extends MediaItem implements Renderable {
    public $number;

    public function __construct($title, $year, $number) {
        parent::__construct($title, $year);
        $this->number = (int)$number;
    }

    public function getType() { return "Журнал"; }

    public function render() {
        $t = htmlspecialchars($this->title);
        $status = "";
        if ($this->isBorrowed) {
            $status = " на руках";
        }
        $class = "card-item";
        if ($this->isBorrowed) {
            $class .= " borrowed";
        }
        return "<div class='$class'><b>$t</b> • " . $this->getType() . " №" . $this->number
            . " <small>Возраст: " . $this->getAge() . " лет$status</small></div>";
    }
}

// вот этот dvd добавили по самостоятельной работе пункт 1
class Dvd extends MediaItem implements Renderable {
    public $duration;

    public function __construct($title, $year, $duration) {
        parent::__construct($title, $year);
        $this->duration = (int)$duration;
    }

    public function getType() { return "DVD"; }

    public function render() {
        $t = htmlspecialchars($this->title);
        $status = "";
        if ($this->isBorrowed) {
            $status = " на руках";
        }
        $class = "card-item";
        if ($this->isBorrowed) {
            $class .= " borrowed";
        }
        return "<div class='$class'>📀 <b>$t</b> • " . $this->getType() . " " . $this->duration . " мин"
            . " <small>Возраст: " . $this->getAge() . " лет$status</small></div>";
    }
}

// ну это менеджер типа вся логика каталога спрятана тут
class Library {
    private $items = [];
    private $file = "library.json";

    // принимаем любого наследника абстракции то есть и книгу и журнал и dvd
    public function add(MediaItem $item) {
        $this->items[] = $item;
    }

    public function all() { return $this->items; }

    // поиск возвращает только подходящие но ключи сохраняем
    // чтобы по ним потом выдавать на руки
    public function search($query) {
        $result = [];
        foreach ($this->items as $key => $item) {
            if ($item->matches(trim($query))) {
                $result[$key] = $item;
            }
        }
        return $result;
    }

    public function count() { return count($this->items); }

    // статистика считаем по типам через instanceof
    public function stats() {
        $books = 0;
        $magazines = 0;
        $dvds = 0;
        foreach ($this->items as $item) {
            if ($item instanceof Book) $books++;
            elseif ($item instanceof Magazine) $magazines++;
            elseif ($item instanceof Dvd) $dvds++;
        }
        return array("book" => $books, "magazine" => $magazines, "dvd" => $dvds);
    }

    // сортировка по году usort меняет массив на месте
    public function sortByYear() {
        usort($this->items, function($a, $b) {
            if ($a->year < $b->year) return -1;
            if ($a->year > $b->year) return 1;
            return 0;
        });
    }

    // сохраняем в json и обязательно пишем поле type
    // без него при загрузке не понять какой класс создавать
    public function save() {
        $data = [];
        foreach ($this->items as $item) {
            $data[] = $this->itemToArray($item);
        }
        file_put_contents($this->file, json_encode($data, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
    }

    public function load() {
        if (!file_exists($this->file)) return;
        $data = json_decode(file_get_contents($this->file), true);
        foreach ($data ?? [] as $a) {
            if ($a["type"] === "book") {
                $item = new Book($a["title"], $a["year"], $a["author"]);
            } elseif ($a["type"] === "magazine") {
                $item = new Magazine($a["title"], $a["year"], $a["number"]);
            } elseif ($a["type"] === "dvd") {
                $item = new Dvd($a["title"], $a["year"], $a["duration"]);
            }
            // статус выдачи тоже восстанавливаем если был
            if (!empty($a["borrowed"])) {
                $item->toggleBorrow();
            }
            $this->items[] = $item;
        }
    }

    // объект превращаем в массив для json
    private function itemToArray(MediaItem $item) {
        $base = array(
            "title" => $item->title,
            "year" => $item->year,
            "borrowed" => $item->isBorrowed
        );
        if ($item instanceof Book) {
            return array_merge(array("type" => "book", "author" => $item->author), $base);
        }
        if ($item instanceof Magazine) {
            return array_merge(array("type" => "magazine", "number" => $item->number), $base);
        }
        if ($item instanceof Dvd) {
            return array_merge(array("type" => "dvd", "duration" => $item->duration), $base);
        }
        return $base;
    }
}

// ===== тут контроллер то есть обработка действий =====
$lib = new Library();
$lib->load();

// добавление издания
if (isset($_POST["title"], $_POST["year"], $_POST["kind"])) {
    $title = trim($_POST["title"]);
    $year = (int)$_POST["year"];
    if ($title !== "" && $year > 1400 && $year < (int)date("Y") + 1) {
        $kind = $_POST["kind"];
        if ($kind === "book") {
            $lib->add(new Book($title, $year, trim($_POST["author"] ?? "")));
        } elseif ($kind === "magazine") {
            $lib->add(new Magazine($title, $year, (int)($_POST["number"] ?? 0)));
        } elseif ($kind === "dvd") {
            $lib->add(new Dvd($title, $year, (int)($_POST["duration"] ?? 0)));
        }
        $lib->save();
        header("Location: index.php");
        exit;
    }
}

// выдача на руки по ключу массива
if (isset($_GET["borrow"])) {
    $idx = (int)$_GET["borrow"];
    $all = $lib->all();
    if (isset($all[$idx])) {
        $all[$idx]->toggleBorrow();
        $lib->save();
    }
    header("Location: index.php");
    exit;
}

// сортировка по году
if (isset($_GET["sort"]) && $_GET["sort"] === "year") {
    $lib->sortByYear();
}

// поиск через гет чтобы можно было в закладки сохранить
$query = $_GET["q"] ?? "";
$found = $lib->search($query);
$stats = $lib->stats();
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <title>Библиотека</title>
    <style>
        body { font-family: sans-serif; max-width: 700px; margin: 40px auto; padding: 0 20px; }
        .card-item { border: 1px solid #ccc; border-radius: 8px; padding: 10px 14px; margin: 8px 0; }
        .card-item.borrowed { background: #eee; color: #777; }
        form { margin: 14px 0; padding: 12px; background: #f7f7f7; border-radius: 8px; }
        .stats { font-size: 0.9em; color: #555; }
        a { color: #047857; text-decoration: none; margin-right: 10px; }
    </style>
</head>
<body>
    <h1>Электронная библиотека</h1>

    <!-- форма поиска -->
    <form method="get">
        <input type="text" name="q" placeholder="Поиск по названию или автору"
               value="<?= htmlspecialchars($query) ?>">
        <button>Найти</button>
        <a href="?sort=year&q=<?= urlencode($query) ?>">Сортировать по году</a>
    </form>

    <!-- форма добавления -->
    <form method="post">
        <b>Добавить издание:</b><br>
        <select name="kind">
            <option value="book">Книга</option>
            <option value="magazine">Журнал</option>
            <option value="dvd">DVD</option>
        </select>
        <input type="text" name="title" placeholder="Название" required>
        <input type="number" name="year" placeholder="Год" required>
        <input type="text" name="author" placeholder="Автор (для книги)">
        <input type="number" name="number" placeholder="Номер (для журнала)">
        <input type="number" name="duration" placeholder="Минуты (для DVD)">
        <button>Добавить</button>
    </form>

    <!-- статистика -->
    <p class="stats">
        Найдено изданий: <b><?= count($found) ?></b>
        (всего в библиотеке: <?= $lib->count() ?> —
        книг: <?= $stats["book"] ?>,
        журналов: <?= $stats["magazine"] ?>,
        dvd: <?= $stats["dvd"] ?>)
    </p>

    <!-- карточки рендерим через интерфейс -->
    <?php foreach ($found as $key => $item): ?>
        <?= $item->render() ?>
        <a href="?borrow=<?= $key ?>&q=<?= urlencode($query) ?>">
            <?php if ($item->isBorrowed): ?>
                Вернуть
            <?php else: ?>
                Выдать
            <?php endif; ?>
        </a>
    <?php endforeach; ?>

    <?php if (count($found) === 0): ?>
        <p>Ничего не найдено. Добавьте первое издание!</p>
    <?php endif; ?>
</body>
</html>