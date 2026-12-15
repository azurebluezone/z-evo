<?php

namespace App\Http\Controllers\Admin\Ai;

use App\Http\Controllers\Controller;
use App\Models\AiAction;
use App\Services\Ai\AiActionExecutor;
use App\Services\Ai\AiActionProposalService;
use App\Services\Ai\AiApprovalToken;
use App\Services\Ai\AiAuditService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class AiActionController extends Controller
{
    public function __construct(
        private AiApprovalToken $tokens,
        private AiActionExecutor $executor,
        private AiAuditService $audit,
        private AiActionProposalService $proposals,
    ) {
        $this->middleware('permission:ai-approval-list', ['only' => ['index']]);
        $this->middleware('permission:ai-approval-manage', ['only' => ['propose', 'approve', 'execute', 'reject']]);
    }

    public function index(): View
    {
        $actions = AiAction::query()->latest('id')->limit(50)->get();

        return view('backEnd.ai.approvals', [
            'actions' => $actions,
            'summaries' => $actions->mapWithKeys(fn (AiAction $action) => [
                $action->id => $this->proposals->summarize($action),
            ]),
        ]);
    }

    public function propose(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'code' => ['required', 'alpha_dash', 'max:32'],
            'type' => ['required', 'in:percent,fixed'],
            'value' => ['required', 'numeric', 'min:0.01', 'max:1000000'],
            'min_amount' => ['nullable', 'numeric', 'min:0', 'max:1000000'],
            'usage_limit' => ['nullable', 'integer', 'min:0', 'max:1000000'],
        ]);

        $payload = [
            'code' => strtoupper((string) $data['code']),
            'type' => (string) $data['type'],
            'value' => (float) $data['value'],
            'min_amount' => (float) ($data['min_amount'] ?? 0),
            'usage_limit' => (int) ($data['usage_limit'] ?? 0),
        ];

        $action = $this->proposals->propose('create_coupon', $payload);

        $this->audit->record('proposal.created', 'ai_action', $action->id, [], [
            'action_type' => $action->action_type,
            'code' => $payload['code'],
        ]);

        return back()->with('success', 'Coupon proposal '.$payload['code'].' is pending approval.');
    }

    public function approve(Request $request, AiAction $action): View|RedirectResponse
    {
        if ($request->has('ids')) {
            abort(422, 'Bulk approval is not allowed.');
        }

        if (! in_array($action->status, ['pending', 'approved'], true) || $action->approval_used_at !== null) {
            return back()->with('error', 'Only an open action can be approved.');
        }

        $token = $this->tokens->issue($action);
        $this->audit->record('approval.issued', 'ai_action', $action->id, [], [
            'action_type' => $action->action_type,
        ]);

        return view('backEnd.ai.approval-confirm', [
            'action' => $action,
            'token' => $token,
            'expiresAt' => $action->approval_expires_at,
            'summary' => $this->proposals->summarize($action),
        ]);
    }

    public function execute(Request $request, AiAction $action): RedirectResponse
    {
        if ($request->has('ids')) {
            abort(422, 'Bulk approval is not allowed.');
        }

        $data = $request->validate([
            'token' => ['required', 'string', 'max:4096'],
        ]);

        if (! $this->tokens->verify($action, (string) $data['token'])) {
            return redirect()
                ->route('admin.ai.approvals.index')
                ->with('error', 'The approval token is invalid, expired, or already used.');
        }

        try {
            $result = DB::transaction(function () use ($action, $data): array {
                $result = $this->executor->execute($action);

                $action->forceFill([
                    'status' => 'executed',
                    'approved_by' => auth()->id(),
                    'approved_at' => $action->approved_at ?? now(),
                    'executed_at' => now(),
                    'result_json' => $result,
                ])->save();

                $this->tokens->consume($action);

                return $result;
            });
        } catch (\Throwable $error) {
            $action->forceFill([
                'status' => 'failed',
                'result_json' => ['error' => $error->getMessage()],
            ])->save();
            $this->tokens->consume($action);
            $this->audit->record('approval.failed', 'ai_action', $action->id, [], [
                'error' => $error->getMessage(),
            ]);

            return redirect()
                ->route('admin.ai.approvals.index')
                ->with('error', 'Action execution failed: '.$error->getMessage());
        }

        $this->audit->record('approval.executed', 'ai_action', $action->id, [], $result);

        return redirect()
            ->route('admin.ai.approvals.index')
            ->with('success', 'Action '.$action->id.' executed once. Replay is blocked.');
    }

    public function reject(Request $request, AiAction $action): RedirectResponse
    {
        if ($request->has('ids')) {
            abort(422, 'Bulk rejection is not allowed.');
        }

        $data = $request->validate([
            'reason' => ['required', 'string', 'min:5', 'max:500'],
        ]);

        if (! in_array($action->status, ['pending', 'approved'], true)) {
            return back()->with('error', 'This action can no longer be rejected.');
        }

        $action->forceFill([
            'status' => 'rejected',
            'reject_reason' => $data['reason'],
            'approved_by' => auth()->id(),
            'approval_token_hash' => null,
            'approval_expires_at' => null,
        ])->save();

        $this->audit->record('approval.rejected', 'ai_action', $action->id, [], [
            'reason' => $data['reason'],
        ]);

        return back()->with('success', 'Action '.$action->id.' rejected.');
    }
}
