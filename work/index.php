<?php
// короче тут класс одной задачи
class Task {
    public $id;
    public $title;
    public $done = false;
    public $priority = 'normal';
    public $createdAt;

    // конструктор ну тут всё понятно создаём задачу
    public function __construct($id, $title, $priority = 'normal') {
        $this->id = $id;
        $this->title = $title;
        $this->priority = $priority;
        $this->done = false;
        $this->createdAt = date('d.m.Y H:i');
    }

    // переключает выполнено/не выполнено типа галочку ставит
    public function toggle() {
        $this->done = !$this->done;
    }

    // превращает объект в массив ну чтобы в json сохранить можно было
    public function toArray() {
        return [
            "id"        => $this->id,
            "title"     => $this->title,
            "done"      => $this->done,
            "priority"  => $this->priority,
            "createdAt" => $this->createdAt,
        ];
    }

    // обратная операция из массива делаем объект
    public static function fromArray($a) {
        $task = new Task($a["id"], $a["title"], $a["priority"] ?? 'normal');
        $task->done = $a["done"];
        $task->createdAt = $a["createdAt"] ?? date('d.m.Y H:i');
        return $task;
    }
}

// это уже менеджер задач типа коллекция
class TaskList {
    private $tasks = [];
    private $file = "tasks.json";

    public function add(Task $t) {
        $this->tasks[] = $t;
    }

    public function all() {
        return $this->tasks;
    }

    // ищет максимальный id и прибавляет 1 чтобы новый id был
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

    // удаляет задачу по id ну там array_filter оставляет все кроме нужного
    public function remove($id) {
        $this->tasks = array_values(array_filter(
            $this->tasks,
            fn($t) => $t->id !== $id
        ));
    }

    // счётчики задач всего выполнено и активных
    public function countTotal() { return count($this->tasks); }
    public function countDone() {
        return count(array_filter($this->tasks, fn($t) => $t->done));
    }
    public function countActive() { return $this->countTotal() - $this->countDone(); }

    // фильтр по статусу
    public function filter($mode) {
        if ($mode === 'active') {
            return array_values(array_filter($this->tasks, fn($t) => !$t->done));
        }
        if ($mode === 'done') {
            return array_values(array_filter($this->tasks, fn($t) => $t->done));
        }
        return $this->tasks;
    }

    // сортировка сначала важные невыполненные потом обычные потом выполненные
    // usort это типа своя сортировка по правилу
    public function sortTasks() {
        usort($this->tasks, function($a, $b) {
            if ($a->done !== $b->done) return $a->done ? 1 : -1;
            $aImp = $a->priority === 'important' ? 0 : 1;
            $bImp = $b->priority === 'important' ? 0 : 1;
            if ($aImp !== $bImp) return $aImp - $bImp;
            return 0;
        });
    }

    // сохраняет всё в json файл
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

    // загружает из файла если он есть
    public function load() {
        if (!file_exists($this->file)) return;
        $data = json_decode(file_get_contents($this->file), true);
        foreach ($data ?? [] as $a) {
            $this->tasks[] = Task::fromArray($a);
        }
    }
}

// ну тут обработка действий пользователя
$list = new TaskList();
$list->load();

// добавление задачи
if (isset($_POST['title']) && trim($_POST['title']) !== '') {
    $priority = $_POST['priority'] ?? 'normal';
    $list->add(new Task($list->nextId(), trim($_POST['title']), $priority));
    $list->save();
    header("Location: index.php");
    exit;
}

// переключение статуса
if (isset($_GET['toggle'])) {
    $task = $list->find((int)$_GET['toggle']);
    if ($task) {
        $task->toggle();
        $list->save();
    }
    header("Location: index.php");
    exit;
}

// удаление
if (isset($_GET['delete'])) {
    $list->remove((int)$_GET['delete']);
    $list->save();
    header("Location: index.php");
    exit;
}

// фильтр и сортировка для вывода
$filter = $_GET['filter'] ?? 'all';
$tasks = $list->filter($filter);
usort($tasks, function($a, $b) {
    if ($a->done !== $b->done) return $a->done ? 1 : -1;
    $aImp = $a->priority === 'important' ? 0 : 1;
    $bImp = $b->priority === 'important' ? 0 : 1;
    if ($aImp !== $bImp) return $aImp - $bImp;
    return 0;
});
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <title>Мой список задач</title>
    <style>
        body { font-family: sans-serif; max-width: 600px; margin: 40px auto; padding: 0 20px; }
        .done { text-decoration: line-through; color: #888; }
        li { margin: 6px 0; }
        a { color: #047857; text-decoration: none; margin-right: 8px; }
        .date { font-size: 0.8em; color: #999; display: block; }
        .stats { background: #f0f9ff; padding: 10px; border-radius: 6px; margin-bottom: 15px; }
        .filters a { margin-right: 12px; }
        .filters a.active { font-weight: bold; }
    </style>
</head>
<body>
    <h1>Мой список задач</h1>

    <!-- статистика -->
    <div class="stats">
        Всего задач: <b><?= $list->countTotal() ?></b>,
        выполнено: <b><?= $list->countDone() ?></b>,
        осталось: <b><?= $list->countActive() ?></b>
    </div>

    <!-- ссылки фильтра -->
    <div class="filters">
        <a href="?filter=all" class="<?= $filter==='all'?'active':'' ?>">Все</a>
        <a href="?filter=active" class="<?= $filter==='active'?'active':'' ?>">Активные</a>
        <a href="?filter=done" class="<?= $filter==='done'?'active':'' ?>">Выполненные</a>
    </div>

    <!-- форма добавить задачу -->
    <form method="post" style="margin: 15px 0;">
        <input type="text" name="title" placeholder="Новая задача" required style="width: 60%;">
        <select name="priority">
            <option value="normal">Обычная</option>
            <option value="important">Важная</option>
        </select>
        <button type="submit">Добавить</button>
    </form>

    <!-- список задач -->
    <ul>
        <?php foreach ($tasks as $t): ?>
            <li class="<?= $t->done ? 'done' : '' ?>">
                <?= $t->priority === 'important' ? '🔥 ' : '' ?>
                <?= htmlspecialchars($t->title) ?>
                <span class="date"><?= $t->createdAt ?></span>
                <a href="?toggle=<?= $t->id ?>"><?= $t->done ? '↺' : '✓' ?></a>
                <a href="?delete=<?= $t->id ?>">✕</a>
            </li>
        <?php endforeach; ?>
    </ul>

    <?php if (count($tasks) === 0): ?>
        <p>Задач нет. Добавьте первую!</p>
    <?php endif; ?>
</body>
</html>