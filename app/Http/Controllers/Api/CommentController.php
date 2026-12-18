<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Comment;
use Illuminate\Http\Request;

class CommentController extends Controller
{
    private function client(Comment $c): array
    {
        return ['id' => $c->id, 'user' => $c->user?->name, 'user_id' => $c->user_id, 'page_uid' => $c->page_uid, 'component_id' => $c->component_id, 'body' => $c->body, 'resolved' => (bool) $c->resolved, 'created_at' => $c->created_at?->toIso8601String()];
    }

    public function index($id)
    {
        $p = $this->viewable($id);
        return ['comments' => Comment::with('user')->where('project_id', $p->id)->orderByDesc('id')->get()->map(fn ($c) => $this->client($c))];
    }

    public function store(Request $r, $id)
    {
        $p = $this->viewable($id); // penelaah juga boleh memberi catatan
        $data = $r->validate(['body' => 'required|string|max:3000', 'page_uid' => 'nullable|string|max:40', 'component_id' => 'nullable|string|max:40']);
        $c = Comment::create(['project_id' => $p->id, 'user_id' => $this->user()->id] + $data);
        return ['comment' => $this->client($c->load('user'))];
    }

    public function resolve(Request $r, $commentId)
    {
        $c = Comment::findOrFail($commentId);
        $this->viewable($c->project_id);
        $c->update(['resolved' => $r->boolean('resolved', true)]);
        return ['comment' => $this->client($c->load('user'))];
    }

    public function destroy($commentId)
    {
        $c = Comment::findOrFail($commentId);
        $this->viewable($c->project_id);
        abort_unless($c->user_id === $this->user()->id, 403, 'Hanya penulis komentar yang dapat menghapusnya.');
        $c->delete();
        return ['ok' => true];
    }
}
