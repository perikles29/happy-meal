<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Models\FamilyTodo;
use App\Models\Profile;
use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;
use PDO;

class FamilyTodoController
{
    private PDO $db;
    private FamilyTodo $todoModel;
    private Profile $profileModel;

    public function __construct(PDO $db, array $config)
    {
        $this->db = $db;
        $this->todoModel = new FamilyTodo($db);
        $this->profileModel = new Profile($db);
    }

    /**
     * List all todos for family
     */
    public function index(Request $request, Response $response): Response
    {
        $familyId = $request->getAttribute('family_id');
        $queryParams = $request->getQueryParams();

        $filters = [];
        if (!empty($queryParams['status'])) {
            $filters['status'] = $queryParams['status'];
        }
        if (!empty($queryParams['assignee_id'])) {
            $filters['assignee_id'] = (int)$queryParams['assignee_id'];
        }
        if (!empty($queryParams['priority'])) {
            $filters['priority'] = $queryParams['priority'];
        }

        $todos = $this->todoModel->getFamilyTodos($familyId, $filters);
        $stats = $this->todoModel->getStats($familyId);

        return $this->json($response, [
            'success' => true,
            'todos' => $todos,
            'stats' => $stats,
        ]);
    }

    /**
     * Get upcoming todos for dashboard
     */
    public function upcoming(Request $request, Response $response): Response
    {
        $familyId = $request->getAttribute('family_id');
        $limit = (int)($request->getQueryParams()['limit'] ?? 5);

        $todos = $this->todoModel->getUpcoming($familyId, $limit);
        $stats = $this->todoModel->getStats($familyId);

        return $this->json($response, [
            'success' => true,
            'todos' => $todos,
            'stats' => $stats,
        ]);
    }

    /**
     * Get single todo
     */
    public function show(Request $request, Response $response, array $args): Response
    {
        $familyId = $request->getAttribute('family_id');
        $todoId = (int)$args['id'];

        $todo = $this->todoModel->getTodoWithDetails($todoId);

        if (!$todo || $todo['family_id'] !== $familyId) {
            return $this->json($response, ['success' => false, 'error' => 'Todo nicht gefunden'], 404);
        }

        return $this->json($response, [
            'success' => true,
            'todo' => $todo,
        ]);
    }

    /**
     * Create new todo
     */
    public function create(Request $request, Response $response): Response
    {
        $familyId = $request->getAttribute('family_id');
        $profileId = $request->getAttribute('profile_id');
        $data = $request->getParsedBody();

        // Validate
        if (empty($data['title'])) {
            return $this->json($response, ['success' => false, 'error' => 'Titel erforderlich'], 400);
        }

        // Validate priority
        $validPriorities = ['low', 'medium', 'high'];
        if (!empty($data['priority']) && !in_array($data['priority'], $validPriorities)) {
            return $this->json($response, ['success' => false, 'error' => 'Ungültige Priorität'], 400);
        }

        // Validate assignees belong to family
        if (!empty($data['assignee_ids'])) {
            foreach ($data['assignee_ids'] as $assigneeId) {
                $profile = $this->profileModel->find((int)$assigneeId);
                if (!$profile || $profile['family_id'] !== $familyId) {
                    return $this->json($response, ['success' => false, 'error' => 'Ungültiger Zugewiesener'], 400);
                }
            }
        }

        try {
            $todoId = $this->todoModel->createTodo([
                'family_id' => $familyId,
                'created_by_profile_id' => $profileId,
                'title' => $data['title'],
                'description' => $data['description'] ?? null,
                'priority' => $data['priority'] ?? 'medium',
                'deadline' => $data['deadline'] ?? null,
                'assignee_ids' => $data['assignee_ids'] ?? [],
            ]);

            $todo = $this->todoModel->getTodoWithDetails($todoId);

            return $this->json($response, [
                'success' => true,
                'todo' => $todo,
            ], 201);
        } catch (\Exception $e) {
            return $this->json($response, ['success' => false, 'error' => $e->getMessage()], 500);
        }
    }

    /**
     * Update todo
     */
    public function update(Request $request, Response $response, array $args): Response
    {
        $familyId = $request->getAttribute('family_id');
        $todoId = (int)$args['id'];
        $data = $request->getParsedBody();

        $todo = $this->todoModel->find($todoId);

        if (!$todo || $todo['family_id'] !== $familyId) {
            return $this->json($response, ['success' => false, 'error' => 'Todo nicht gefunden'], 404);
        }

        // Validate status
        $validStatuses = ['open', 'in_progress', 'done', 'cancelled'];
        if (!empty($data['status']) && !in_array($data['status'], $validStatuses)) {
            return $this->json($response, ['success' => false, 'error' => 'Ungültiger Status'], 400);
        }

        // Validate priority
        $validPriorities = ['low', 'medium', 'high'];
        if (!empty($data['priority']) && !in_array($data['priority'], $validPriorities)) {
            return $this->json($response, ['success' => false, 'error' => 'Ungültige Priorität'], 400);
        }

        // Validate assignees belong to family
        if (!empty($data['assignee_ids'])) {
            foreach ($data['assignee_ids'] as $assigneeId) {
                $profile = $this->profileModel->find((int)$assigneeId);
                if (!$profile || $profile['family_id'] !== $familyId) {
                    return $this->json($response, ['success' => false, 'error' => 'Ungültiger Zugewiesener'], 400);
                }
            }
        }

        try {
            $this->todoModel->updateTodo($todoId, $data);
            $updated = $this->todoModel->getTodoWithDetails($todoId);

            return $this->json($response, [
                'success' => true,
                'todo' => $updated,
            ]);
        } catch (\Exception $e) {
            return $this->json($response, ['success' => false, 'error' => $e->getMessage()], 500);
        }
    }

    /**
     * Quick status update
     */
    public function updateStatus(Request $request, Response $response, array $args): Response
    {
        $familyId = $request->getAttribute('family_id');
        $todoId = (int)$args['id'];
        $data = $request->getParsedBody();

        $todo = $this->todoModel->find($todoId);

        if (!$todo || $todo['family_id'] !== $familyId) {
            return $this->json($response, ['success' => false, 'error' => 'Todo nicht gefunden'], 404);
        }

        $validStatuses = ['open', 'in_progress', 'done', 'cancelled'];
        if (empty($data['status']) || !in_array($data['status'], $validStatuses)) {
            return $this->json($response, ['success' => false, 'error' => 'Ungültiger Status'], 400);
        }

        $this->todoModel->updateTodo($todoId, ['status' => $data['status']]);
        $updated = $this->todoModel->getTodoWithDetails($todoId);

        return $this->json($response, [
            'success' => true,
            'todo' => $updated,
        ]);
    }

    /**
     * Delete todo
     */
    public function delete(Request $request, Response $response, array $args): Response
    {
        $familyId = $request->getAttribute('family_id');
        $todoId = (int)$args['id'];

        $todo = $this->todoModel->find($todoId);

        if (!$todo || $todo['family_id'] !== $familyId) {
            return $this->json($response, ['success' => false, 'error' => 'Todo nicht gefunden'], 404);
        }

        // Delete assignees first
        $stmt = $this->db->prepare("DELETE FROM family_todo_assignees WHERE todo_id = :todo_id");
        $stmt->execute(['todo_id' => $todoId]);

        // Delete todo
        $this->todoModel->delete($todoId);

        return $this->json($response, ['success' => true, 'message' => 'Todo gelöscht']);
    }

    private function json(Response $response, array $data, int $status = 200): Response
    {
        $response->getBody()->write(json_encode($data, JSON_UNESCAPED_UNICODE));
        return $response
            ->withStatus($status)
            ->withHeader('Content-Type', 'application/json');
    }
}
