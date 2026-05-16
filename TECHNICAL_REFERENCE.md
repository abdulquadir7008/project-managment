# 🔧 Technical Reference - Task Management API

## Database Schema

### tasks.json Structure

```json
{
  "tA1B2C3D": {
    "id": "tA1B2C3D",                    // Unique 9-char ID (t + MD5 hash)
    "client_id": "cF34E57A4",            // References clients.json
    "type": "Development",               // From TASK_TYPES constant
    "description": "Custom feature",     // User-facing task name
    "progress": 75,                      // Integer 0-100
    "status": "in-progress",             // Auto: pending|in-progress|completed
    "cost": 5000,                        // Numeric cost in rupees
    "created": "2026-04-08 10:30:00",   // ISO datetime
    "completed": null,                   // ISO datetime or null
    "notes": "Implementation notes"      // Optional text
  }
}
```

---

## PHP Functions

### Data Helpers

#### `loadTasks(): array`
Loads all tasks from tasks.json

```php
$tasks = loadTasks(); // Returns array of all tasks
```

#### `saveTasks(array $t): void`
Saves tasks array to tasks.json

```php
saveTasks($allTasks);
```

#### `getClientTasks(string $cid): array`
Gets all tasks for a specific client

```php
$clientTasks = getClientTasks('cF34E57A4');
// Returns: ['tA1B2C3D' => [...], 'tE4F5G6H' => [...]]
```

#### `getTaskStatus(int $progress): string`
Returns status based on progress value

```php
$status = getTaskStatus(75);  // Returns "in-progress"
$status = getTaskStatus(0);   // Returns "pending"
$status = getTaskStatus(100); // Returns "completed"
```

#### `taskTotal(array $tasks): float`
Calculates total cost of completed tasks

```php
$cost = taskTotal($clientTasks); // Sum of all completed task costs
```

#### `totalCostWithTasks(array $c): float`
Gets total cost including services AND completed tasks

```php
$fullCost = totalCostWithTasks($client);
// = domain_cost + email_cost + server_cost + completed_tasks_cost
```

---

## Task ID Generation

```php
// New task ID format:
$tid = 't' . strtoupper(substr(md5(uniqid()),0,8));
// Example: tA1B2C3D
```

---

## Form Actions

### add_task

Creates a new task

**POST Parameters:**
```
action: "add_task"
client_id: string (required)
task_type: string (required) - from TASK_TYPES
task_desc: string (required)
task_cost: float (optional, default 0)
task_notes: string (optional)
```

**Process:**
1. New task created with progress=0, status="pending"
2. Task saved to tasks.json
3. History entry created
4. Redirect to client detail page

### update_task

Updates task progress (and auto-completes if 100%)

**POST Parameters:**
```
action: "update_task"
client_id: string (required)
task_id: string (required)
progress: integer 0-100 (required)
task_notes: string (optional)
```

**Process:**
1. Task progress updated
2. Status auto-calculated
3. If progress=100 and was not completed:
   - completed timestamp set
   - History entry logs completion with cost
4. Task saved
5. Redirect to client detail page

### delete_task

Deletes a task

**POST Parameters:**
```
action: "delete_task"
client_id: string (required)
task_id: string (required)
```

**Process:**
1. Task removed from tasks.json
2. History entry created
3. Redirect to client detail page

---

## UI Components

### Progress Slider
```html
<input type="range" name="progress" min="0" max="100" value="0" 
       class="progress-slider" data-task-id="tA1B2C3D">
```

**JavaScript**: Real-time percentage display updates as slider moves

### Task Badge
```html
<span class="task-badge status-completed">Completed</span>
```

**Classes:**
- `.task-badge.status-pending` - Orange
- `.task-badge.status-in-progress` - Blue
- `.task-badge.status-completed` - Green

### Task Type Icon
From TASK_TYPES constant:
```php
echo TASK_TYPES[$task['type']] ?? '📌'; // Returns emoji
```

---

## History Integration

Task actions logged to history.json:

### Task Created
```
type: "task"
note: "Task created: Development — Custom feature"
```

### Task Completed
```
type: "task"  
note: "Task completed: Custom feature (₹5000 added to bill)"
```

### Task Deleted
```
type: "task"
note: "Task deleted: Custom feature"
```

**History Entry Format:**
```php
addHistory($clientId, 'task', 'Task created: Development — Description');
```

---

## JavaScript Functions

### openTaskForm(clientId, taskId = null)
Opens task modal for creating or editing

```javascript
openTaskForm('cF34E57A4');           // New task
openTaskForm('cF34E57A4', 'tA1B2C3D'); // Edit existing
```

### closeTaskModal()
Closes task modal

```javascript
closeTaskModal();
```

### deleteTask(clientId, taskId)
Deletes task with confirmation

```javascript
deleteTask('cF34E57A4', 'tA1B2C3D');
```

### Progress Slider Handler
Automatically updates % display:
```javascript
slider.addEventListener('input', function() {
  this.parentElement.querySelector('.progress-val').textContent = this.value + '%';
});
```

---

## Constants

```php
define('TASKS_FILE', __DIR__ . '/data/tasks.json');

define('TASK_TYPES', [
    'Development' => '💻',
    'Maintenance' => '🔧',
    'Support' => '🛟',
    'Consulting' => '📋',
    'Bug Fix' => '🐛',
    'Custom' => '📌'
]);
```

---

## Query Examples

### Get All Tasks for Client
```php
$tasks = getClientTasks('cF34E57A4');
foreach($tasks as $taskId => $task) {
    echo $task['description'] . ': ' . $task['progress'] . '%';
}
```

### Get Total Cost of Completed Tasks
```php
$tasks = getClientTasks('cF34E57A4');
$completed = taskTotal($tasks); // ₹15000
```

### Get Task by ID
```php
$tasks = loadTasks();
$task = $tasks['tA1B2C3D'] ?? null;
```

### Filter Tasks by Status
```php
$tasks = getClientTasks('cF34E57A4');
$completed = array_filter($tasks, fn($t) => $t['status'] === 'completed');
```

### Calculate Progress Average
```php
$tasks = getClientTasks('cF34E57A4');
$avg = array_sum(array_column($tasks, 'progress')) / count($tasks);
```

---

## Error Handling

### Missing Client
If client_id not in clients.json:
- Task is created anyway
- May cause orphaned tasks
- Consider adding validation:
```php
if (!isset($data[$cid])) {
    die('Client not found');
}
```

### Invalid Progress
Progress clamped to 0-100:
```php
$progress = max(0, min(100, intval($progress)));
```

### Missing Task Type
Falls back to 'Custom':
```php
echo TASK_TYPES[$task['type']] ?? '📌';
```

---

## Performance Notes

- **getTasks()**: O(n) - loads entire file, consider indexing for large datasets
- **getClientTasks()**: O(n) - filters all tasks, could use client_id index
- **taskTotal()**: O(n) - sums completed tasks
- **For 1000+ tasks**: Consider:
  - Per-client task files
  - Database migration
  - Caching completed totals

---

## Data Integrity

### Referential Integrity
- Tasks reference client_id from clients.json
- Deleting client doesn't auto-delete tasks
- Orphaned tasks possible if client deleted

### Backup Recommendation
```bash
# Backup before large operations
cp data/tasks.json data/tasks.json.backup
```

### Validation
```php
// Validate before saving:
if (empty($task['description'])) {
    throw new Exception('Description required');
}
if ($task['cost'] < 0) {
    throw new Exception('Cost must be positive');
}
if ($task['progress'] < 0 || $task['progress'] > 100) {
    throw new Exception('Progress must be 0-100');
}
```

---

## Extending Task Types

Add new task type to TASK_TYPES constant:

```php
define('TASK_TYPES', [
    'Development' => '💻',
    'Maintenance' => '🔧',
    'Support' => '🛟',
    'Consulting' => '📋',
    'Bug Fix' => '🐛',
    'Custom' => '📌',
    'Training' => '🎓',      // NEW
    'Documentation' => '📚'  // NEW
]);
```

Changes auto-reflect in:
- Task type dropdown
- Task type display
- Icon display

---

## Related Features

- **Client Total**: See `totalCostWithTasks()` function
- **History**: Tasks logged via `addHistory()` function  
- **Invoices**: Include completed tasks in `_GET['invoice']` page
- **CSV Export**: Should include task costs in future version

