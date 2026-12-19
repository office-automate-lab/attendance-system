<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Controller\Controller;
use App\Core\Request;
use App\Core\Response;
use App\Core\Validator;
use App\Repository\DepartmentRepository;

final class DepartmentController extends Controller
{
    public function index(Request $req): Response
    {
        return $this->page([], []);
    }

    public function store(Request $req): Response
    {
        [$name, $sort, $errors] = $this->validate($req, 0);
        if ($errors !== []) {
            return $this->page($errors, ['name' => $name, 'sort_order' => $sort], 422);
        }
        $id = (new DepartmentRepository($this->pdo))->create($name, (int) $sort);
        $this->audit->log('department.create', 'department', $id, "部署「{$name}」を登録");
        return $this->redirect('/admin/departments', "部署「{$name}」を登録しました。");
    }

    public function update(Request $req, array $p): Response
    {
        $repo = new DepartmentRepository($this->pdo);
        $dept = $this->found($repo->find($p['id']));
        [$name, $sort, $errors] = $this->validate($req, (int) $dept['id']);
        if ($errors !== []) {
            return $this->redirect('/admin/departments', reset($errors), 'error');
        }
        $repo->update((int) $dept['id'], $name, (int) $sort);
        $this->audit->log('department.update', 'department', (int) $dept['id'], "部署「{$dept['name']}」を編集" . ($dept['name'] !== $name ? " (名称 → {$name})" : ''));
        return $this->redirect('/admin/departments', '部署を保存しました。');
    }

    public function toggle(Request $req, array $p): Response
    {
        $repo = new DepartmentRepository($this->pdo);
        $dept = $this->found($repo->find($p['id']));
        if ((int) $dept['is_active'] === 1) {
            $members = $repo->activeMemberCount((int) $dept['id']);
            if ($members > 0) {
                return $this->redirect('/admin/departments', "「{$dept['name']}」には在籍中の社員が {$members} 人いるため無効にできません。先に社員の部署を変更してください。", 'error');
            }
            $repo->setActive((int) $dept['id'], false);
            $this->audit->log('department.deactivate', 'department', (int) $dept['id'], "部署「{$dept['name']}」を無効化");
            return $this->redirect('/admin/departments', "部署「{$dept['name']}」を無効にしました。");
        }
        $repo->setActive((int) $dept['id'], true);
        $this->audit->log('department.activate', 'department', (int) $dept['id'], "部署「{$dept['name']}」を有効化");
        return $this->redirect('/admin/departments', "部署「{$dept['name']}」を有効にしました。");
    }

    /** @return array{0:string,1:string,2:array<string,string>} */
    private function validate(Request $req, int $exceptId): array
    {
        $data = ['name' => Validator::text($req->post['name'] ?? ''), 'sort_order' => Validator::ascii($req->post['sort_order'] ?? '0')];
        if ($data['sort_order'] === '') {
            $data['sort_order'] = '0';
        }
        $v = (new Validator($data))->required('name', '部署名')->maxLength('name', 50, '部署名')->integer('sort_order', 0, 9999, '並び順');
        if (!$v->has('name') && (new DepartmentRepository($this->pdo))->nameExists($data['name'], $exceptId)) {
            $v->add('name', 'この部署名は既に登録されています。');
        }
        return [$data['name'], $data['sort_order'], $v->errors()];
    }

    /** @param array<string,string> $errors @param array<string,string> $values */
    private function page(array $errors, array $values, int $status = 200): Response
    {
        return $this->view('admin/departments', [
            'title' => '部署管理',
            'rows' => (new DepartmentRepository($this->pdo))->list(),
            'errors' => $errors,
            'values' => $values + ['name' => '', 'sort_order' => '0'],
        ], $status);
    }
}
