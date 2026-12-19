<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Controller\Controller;
use App\Core\Paginator;
use App\Core\Request;
use App\Core\Response;
use App\Core\Validator;
use App\Repository\AnnouncementRepository;

final class AnnouncementController extends Controller
{
    public function index(Request $req): Response
    {
        $repo = new AnnouncementRepository($this->pdo);
        $pager = Paginator::fromRequest($req, $repo->count());
        return $this->view('admin/announcements/index', [
            'title' => 'お知らせ管理',
            'rows' => $repo->page($pager->perPage, $pager->offset()),
            'pager' => $pager,
            'today' => $this->today(),
        ]);
    }

    public function create(Request $req): Response
    {
        return $this->form(null, ['title' => '', 'body' => '', 'publish_from' => $this->today(), 'publish_until' => '', 'is_important' => 0], []);
    }

    public function store(Request $req): Response
    {
        [$data, $errors] = $this->validate($req);
        if ($errors !== []) {
            return $this->form(null, $data, $errors, 422);
        }
        $id = (new AnnouncementRepository($this->pdo))->create($data, $this->userId());
        $this->audit->log('announcement.create', 'announcement', $id, "お知らせ「{$data['title']}」を登録");
        return $this->redirect('/admin/announcements', 'お知らせを登録しました。');
    }

    public function edit(Request $req, array $p): Response
    {
        $a = $this->found((new AnnouncementRepository($this->pdo))->find($p['id']));
        return $this->form($a, $a, []);
    }

    public function update(Request $req, array $p): Response
    {
        $repo = new AnnouncementRepository($this->pdo);
        $a = $this->found($repo->find($p['id']));
        [$data, $errors] = $this->validate($req);
        if ($errors !== []) {
            return $this->form($a, $data, $errors, 422);
        }
        $repo->update((int) $a['id'], $data);
        $this->audit->log('announcement.update', 'announcement', (int) $a['id'], "お知らせ「{$data['title']}」を編集");
        return $this->redirect('/admin/announcements', 'お知らせを保存しました。');
    }

    public function delete(Request $req, array $p): Response
    {
        $repo = new AnnouncementRepository($this->pdo);
        $a = $this->found($repo->find($p['id']));
        $repo->delete((int) $a['id']);
        $this->audit->log('announcement.delete', 'announcement', (int) $a['id'], "お知らせ「{$a['title']}」を削除");
        return $this->redirect('/admin/announcements', 'お知らせを削除しました。');
    }

    /** @return array{0:array<string,mixed>,1:array<string,string>} */
    private function validate(Request $req): array
    {
        $data = [
            'title' => Validator::text($req->post['title'] ?? ''),
            'body' => Validator::text($req->post['body'] ?? ''),
            'publish_from' => Validator::ascii($req->post['publish_from'] ?? ''),
            'publish_until' => Validator::ascii($req->post['publish_until'] ?? ''),
            'is_important' => !empty($req->post['is_important']) ? 1 : 0,
        ];
        $v = (new Validator($data))
            ->required('title', '件名')->maxLength('title', 100, '件名')
            ->required('body', '本文')->maxLength('body', 2000, '本文')
            ->date('publish_from', '掲載開始日')
            ->date('publish_until', '掲載終了日', false);
        if (!$v->has('publish_from') && !$v->has('publish_until') && $data['publish_until'] !== '' && $data['publish_until'] < $data['publish_from']) {
            $v->add('publish_until', '掲載終了日は開始日以降にしてください。');
        }
        if ($data['publish_until'] === '') {
            $data['publish_until'] = null;
        }
        return [$data, $v->errors()];
    }

    /** @param array<string,mixed>|null $a @param array<string,mixed> $values @param array<string,string> $errors */
    private function form(?array $a, array $values, array $errors, int $status = 200): Response
    {
        return $this->view('admin/announcements/form', [
            'title' => $a === null ? 'お知らせの登録' : 'お知らせの編集',
            'a' => $a,
            'values' => $values,
            'errors' => $errors,
        ], $status);
    }
}
