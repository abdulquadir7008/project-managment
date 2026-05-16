# Task Management System - Feature Guide

## 🎯 Overview

Your NexAdmin system now includes a complete **Task Management** module with:
- ✅ **Task Types** - Categorize work (Development, Maintenance, Support, Consulting, Bug Fix, Custom)
- 📊 **Progress Tracking** - Monitor task completion from 0-100%
- ✔️ **Status Tracking** - Pending → In Progress → Completed
- 💰 **Auto-Billing** - Completed tasks automatically add costs to client invoices

---

## 📋 Task Types Available

| Type | Icon | Use Case |
|------|------|----------|
| **Development** | 💻 | New features, coding work |
| **Maintenance** | 🔧 | Updates, fixes, server maintenance |
| **Support** | 🛟 | Technical support, troubleshooting |
| **Consulting** | 📋 | Advisory, strategy, planning |
| **Bug Fix** | 🐛 | Bugs, errors, defects |
| **Custom** | 📌 | Any other type of work |

---

## 🚀 How to Use

### Adding a Task

1. Go to **Client Detail Page** (click any client name)
2. Scroll to **"📌 Tasks & Projects"** section
3. Click **"+ Add Task"** button
4. Fill in:
   - **Task Type**: Select from dropdown
   - **Description**: What needs to be done
   - **Cost (₹)**: How much to charge for this task
   - **Notes**: Additional details (optional)
5. Click **"Save Task"**

### Tracking Progress

1. Find the task in the list
2. Use the **progress slider** to update completion (0-100%)
3. Watch the color change:
   - **🟡 Yellow** = Pending (0%)
   - **🔵 Blue** = In Progress (1-99%)
   - **🟢 Green** = Completed (100%)
4. Click **"Update"** to save

### Completing a Task

- When you move the slider to **100%**, the task automatically:
  - ✅ Marks as "Completed"
  - 💾 Records completion date & time
  - 💰 Adds cost to client's total bill
  - 📝 Creates history entry with amount

### Viewing Task Costs in Client Bill

1. Open **Client Detail** page
2. See **"Annual Total"** includes:
   - Services (Domain + Email + Server)
   - **+ All Completed Tasks**
3. **"Completed Tasks Total"** shows separately in Tasks section
4. Click **"Print Invoice"** to generate official bill with tasks

### Editing or Deleting Tasks

- **Edit**: Click ✏️ icon on any task
- **Delete**: Click 🗑️ icon (cannot be undone)

---

## 📊 Task Data Structure

Each task stores:
```json
{
  "id": "tA1B2C3D",              // Unique task ID
  "client_id": "cF34E57A4",       // Which client
  "type": "Development",          // Task category
  "description": "...",           // What the task is
  "progress": 75,                 // 0-100%
  "status": "in-progress",        // pending, in-progress, completed
  "cost": 5000,                   // Cost in rupees
  "created": "2026-04-08 10:30:00",
  "completed": "2026-04-08 16:45:00",  // Auto-set when = 100%
  "notes": "..."                  // Optional notes
}
```

---

## 🔄 Automatic Features

### Status Auto-Update
- **Progress 0%** → Status: "Pending"
- **Progress 1-99%** → Status: "In Progress"
- **Progress 100%** → Status: "Completed" + records date/time

### History Tracking
Every task action logs automatically:
- ✅ Task created
- ✅ Progress updated
- ✅ Task completed (shows cost added)
- ✅ Task deleted

### Billing Integration
- Completed task costs automatically included in:
  - Client detail page total
  - Client invoices
  - CSV export
  - Financial reports

---

## 💡 Smart Features

### Progress Slider
- Real-time percentage display
- Color-coded status indicator
- Smooth animations
- No page reload needed

### Task Summary
- Shows total cost of all completed tasks
- Separate from service costs
- Updated automatically

### Activity History
- Task changes logged with timestamps
- Shows who made changes (Admin)
- Tracks completion with cost info

---

## 📝 Example Workflow

### Scenario: Design a Website
1. **Create Task**
   - Type: "Development"
   - Description: "Design responsive website"
   - Cost: ₹15,000

2. **Day 1**: Move slider to 25% → "In Progress"
3. **Day 3**: Move slider to 60% → Still "In Progress"
4. **Day 5**: Move slider to 100%
   - Status changes to "Completed"
   - ₹15,000 added to client bill
   - History logs the completion

5. **Invoice**: Client sees ₹15,000 in extra charges
   - Domain renewal: ₹1,500
   - Hosting: ₹6,000
   - **Design Task (Completed): ₹15,000**
   - **Total: ₹22,500**

---

## 🎨 Visual Indicators

### Task Status Colors
- **🟡 Pending**: Light orange (not started)
- **🔵 In Progress**: Light blue (active)
- **🟢 Completed**: Light green (done)

### Progress Bar
- Color gradient: Orange → Blue → Green
- Shows exact percentage
- Updates in real-time

---

## ⚙️ Configuration

To customize task types, edit `index.php`:

```php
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

## 📂 File Structure

```
data/
├── clients.json      // Client info
├── history.json      // Activity log
├── tasks.json        // ← NEW: All tasks
├── notify_log.json   // Email notifications
└── notify_log.json   // WhatsApp log
```

---

## 🔐 Security Notes

- Tasks are client-specific
- Only admin can manage tasks
- Costs are permanently recorded when completed
- Cannot undo task completion (displays in history)

---

## 💰 Billing Example

**Client: Malaunkar**

### Services:
- Domain: ₹1,500/year
- Server: ₹6,000/year
- **Service Total: ₹7,500**

### Completed Tasks:
- Website Design (Completed): ₹5,000
- Custom Plugin (Completed): ₹2,500
- Support Session (Completed): ₹1,000
- **Task Total: ₹8,500**

### **Final Bill: ₹16,000/year**

---

## 🔧 Troubleshooting

### Tasks not showing?
- Check `data/tasks.json` is created
- Ensure client ID matches in task data

### Progress not saving?
- Verify progress field is between 0-100
- Check PHP error logs

### Cost not adding to total?
- Ensure task is marked "completed" (100%)
- Check cost field is numeric

---

## 📞 Need Help?

- Check client detail page for all task info
- View history log for task events
- Export CSV to see tasks in spreadsheet format

