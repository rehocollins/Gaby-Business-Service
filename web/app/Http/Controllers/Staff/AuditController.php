<?php

namespace App\Http\Controllers\Staff;

use App\Domain\Staff\AuditTrail;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** Le journal des actions, pour le propriétaire seul. */
class AuditController extends StaffController
{
    public function index(Request $request, AuditTrail $trail): Response
    {
        $action = $this->string($request->query('action'));

        return $this->page('equipe.journal', ['entries' => $trail->paginate($action), 'action' => $action]);
    }
}
