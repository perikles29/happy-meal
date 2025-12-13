<?php

declare(strict_types=1);

namespace App\Models;

class FamilyTodo extends BaseModel
{
    protected string $table = 'family_todos';

    /**
     * Get all todos for a family with assignees
     */
    public function getFamilyTodos(int $familyId, array $filters = []): array
    {
        $sql = "
            SELECT
                ft.*,
                p.display_name as created_by_name,
                p.avatar_color as created_by_color
            FROM family_todos ft
            LEFT JOIN profiles p ON p.id = ft.created_by_profile_id
            WHERE ft.family_id = :family_id
        ";

        $params = ['family_id' => $familyId];

        // Apply filters
        if (!empty($filters['status'])) {
            if ($filters['status'] === 'active') {
                $sql .= " AND ft.status IN ('open', 'in_progress')";
            } else {
                $sql .= " AND ft.status = :status";
                $params['status'] = $filters['status'];
            }
        }

        if (!empty($filters['assignee_id'])) {
            $sql .= " AND EXISTS (
                SELECT 1 FROM family_todo_assignees fta
                WHERE fta.todo_id = ft.id AND fta.profile_id = :assignee_id
            )";
            $params['assignee_id'] = $filters['assignee_id'];
        }

        if (!empty($filters['priority'])) {
            $sql .= " AND ft.priority = :priority";
            $params['priority'] = $filters['priority'];
        }

        // Order: open first, then by priority and deadline
        $sql .= " ORDER BY
            CASE ft.status
                WHEN 'open' THEN 1
                WHEN 'in_progress' THEN 2
                WHEN 'done' THEN 3
                WHEN 'cancelled' THEN 4
            END,
            CASE ft.priority
                WHEN 'high' THEN 1
                WHEN 'medium' THEN 2
                WHEN 'low' THEN 3
            END,
            ft.deadline ASC NULLS LAST,
            ft.created_at DESC
        ";

        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        $todos = $stmt->fetchAll(\PDO::FETCH_ASSOC);

        // Get assignees for each todo
        foreach ($todos as &$todo) {
            $todo['assignees'] = $this->getAssignees((int)$todo['id']);
        }

        return $todos;
    }

    /**
     * Get single todo with assignees
     */
    public function getTodoWithDetails(int $todoId): ?array
    {
        $sql = "
            SELECT
                ft.*,
                p.display_name as created_by_name,
                p.avatar_color as created_by_color
            FROM family_todos ft
            LEFT JOIN profiles p ON p.id = ft.created_by_profile_id
            WHERE ft.id = :id
        ";

        $stmt = $this->db->prepare($sql);
        $stmt->execute(['id' => $todoId]);
        $todo = $stmt->fetch(\PDO::FETCH_ASSOC);

        if (!$todo) {
            return null;
        }

        $todo['assignees'] = $this->getAssignees($todoId);
        return $todo;
    }

    /**
     * Get assignees for a todo
     */
    public function getAssignees(int $todoId): array
    {
        $sql = "
            SELECT
                p.id,
                p.display_name,
                p.avatar_color
            FROM family_todo_assignees fta
            JOIN profiles p ON p.id = fta.profile_id
            WHERE fta.todo_id = :todo_id
            ORDER BY p.display_name
        ";

        $stmt = $this->db->prepare($sql);
        $stmt->execute(['todo_id' => $todoId]);
        return $stmt->fetchAll(\PDO::FETCH_ASSOC);
    }

    /**
     * Create a new todo
     */
    public function createTodo(array $data): int
    {
        $todoId = $this->create([
            'family_id' => $data['family_id'],
            'created_by_profile_id' => $data['created_by_profile_id'] ?? null,
            'title' => $data['title'],
            'description' => $data['description'] ?? null,
            'priority' => $data['priority'] ?? 'medium',
            'deadline' => $data['deadline'] ?? null,
            'status' => 'open',
        ]);

        // Add assignees
        if (!empty($data['assignee_ids'])) {
            $this->setAssignees($todoId, $data['assignee_ids']);
        }

        return $todoId;
    }

    /**
     * Update todo
     */
    public function updateTodo(int $todoId, array $data): bool
    {
        $updateData = [];

        $allowed = ['title', 'description', 'priority', 'deadline', 'status'];
        foreach ($allowed as $field) {
            if (array_key_exists($field, $data)) {
                $updateData[$field] = $data[$field];
            }
        }

        // If status changed to done, set completed_at
        if (isset($data['status']) && $data['status'] === 'done') {
            $updateData['completed_at'] = date('Y-m-d H:i:s');
        } elseif (isset($data['status']) && $data['status'] !== 'done') {
            $updateData['completed_at'] = null;
        }

        if (!empty($updateData)) {
            $this->update($todoId, $updateData);
        }

        // Update assignees if provided
        if (array_key_exists('assignee_ids', $data)) {
            $this->setAssignees($todoId, $data['assignee_ids'] ?? []);
        }

        return true;
    }

    /**
     * Set assignees for a todo (replaces existing)
     */
    public function setAssignees(int $todoId, array $profileIds): void
    {
        // Remove existing
        $stmt = $this->db->prepare("DELETE FROM family_todo_assignees WHERE todo_id = :todo_id");
        $stmt->execute(['todo_id' => $todoId]);

        // Add new
        if (!empty($profileIds)) {
            $stmt = $this->db->prepare("
                INSERT INTO family_todo_assignees (todo_id, profile_id)
                VALUES (:todo_id, :profile_id)
            ");

            foreach ($profileIds as $profileId) {
                $stmt->execute([
                    'todo_id' => $todoId,
                    'profile_id' => $profileId,
                ]);
            }
        }
    }

    /**
     * Get todo stats for a family
     */
    public function getStats(int $familyId): array
    {
        $sql = "
            SELECT
                COUNT(*) as total,
                SUM(CASE WHEN status = 'open' THEN 1 ELSE 0 END) as open,
                SUM(CASE WHEN status = 'in_progress' THEN 1 ELSE 0 END) as in_progress,
                SUM(CASE WHEN status = 'done' THEN 1 ELSE 0 END) as done,
                SUM(CASE WHEN deadline < DATE('now') AND status NOT IN ('done', 'cancelled') THEN 1 ELSE 0 END) as overdue
            FROM family_todos
            WHERE family_id = :family_id
        ";

        $stmt = $this->db->prepare($sql);
        $stmt->execute(['family_id' => $familyId]);
        return $stmt->fetch(\PDO::FETCH_ASSOC);
    }

    /**
     * Get upcoming todos (for home dashboard)
     */
    public function getUpcoming(int $familyId, int $limit = 5): array
    {
        $sql = "
            SELECT
                ft.*,
                p.display_name as created_by_name,
                p.avatar_color as created_by_color
            FROM family_todos ft
            LEFT JOIN profiles p ON p.id = ft.created_by_profile_id
            WHERE ft.family_id = :family_id
              AND ft.status IN ('open', 'in_progress')
            ORDER BY
                CASE WHEN ft.deadline IS NOT NULL AND ft.deadline < DATE('now') THEN 0 ELSE 1 END,
                ft.deadline ASC NULLS LAST,
                CASE ft.priority
                    WHEN 'high' THEN 1
                    WHEN 'medium' THEN 2
                    WHEN 'low' THEN 3
                END
            LIMIT :limit
        ";

        $stmt = $this->db->prepare($sql);
        $stmt->bindValue(':family_id', $familyId, \PDO::PARAM_INT);
        $stmt->bindValue(':limit', $limit, \PDO::PARAM_INT);
        $stmt->execute();
        $todos = $stmt->fetchAll(\PDO::FETCH_ASSOC);

        foreach ($todos as &$todo) {
            $todo['assignees'] = $this->getAssignees((int)$todo['id']);
        }

        return $todos;
    }
}
