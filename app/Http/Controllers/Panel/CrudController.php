<?php

namespace App\Http\Controllers\Panel;

use App\Panel\Crud\CrudRegistry;
use App\Services\Audit;
use App\Services\Tenancy\Features;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class CrudController extends PanelController
{
    private function resource(string $key)
    {
        $this->requireAdmin();
        $r = CrudRegistry::make($key);
        abort_if($r->feature() && ! Features::enabled($this->company(), $r->feature()), 404);

        return $r;
    }

    public function index(string $key)
    {
        $r = $this->resource($key);

        return view('panel.crud.index', ['r' => $r, 'key' => $key, 'items' => $r->query($this->company())->paginate(50)]);
    }

    public function create(string $key)
    {
        $r = $this->resource($key);

        return view('panel.crud.form', ['r' => $r, 'key' => $key, 'model' => null, 'fields' => $r->fields($this->company())]);
    }

    public function edit(string $key, int $id)
    {
        $r = $this->resource($key);
        $model = $r->query($this->company())->findOrFail($id);

        return view('panel.crud.form', ['r' => $r, 'key' => $key, 'model' => $model, 'fields' => $r->fields($this->company())]);
    }

    public function store(Request $request, string $key)
    {
        return $this->save($request, $key, null);
    }

    public function update(Request $request, string $key, int $id)
    {
        return $this->save($request, $key, $id);
    }

    private function save(Request $request, string $key, ?int $id)
    {
        $r = $this->resource($key);
        $company = $this->company();
        $model = $id ? $r->query($company)->findOrFail($id) : new ($r->model())();
        $data = $request->validate($r->rules($company, $id ? $model : null));
        if ($msg = $r->validateExtra($data, $company, $id ? $model : null)) {
            return back()->withInput()->with('error', $msg);
        }
        DB::transaction(function () use ($r, $model, $data, $company, $request, $id) {
            $r->fill($model, $data, $company);
            $model->save();
            $r->afterSave($model, $data, $company);
            Audit::log($this->ctx($request), 'crud.'.($id ? 'updated' : 'created'), $model);
        });

        return redirect('/zasoby/'.$key)->with('ok', 'Zapisano.');
    }

    public function destroy(Request $request, string $key, int $id)
    {
        $r = $this->resource($key);
        $model = $r->query($this->company())->findOrFail($id);
        try {
            $model->delete();
            Audit::log($this->ctx($request), 'crud.deleted', $model);
        } catch (QueryException) {
            if (array_key_exists('active', $model->getAttributes())) {
                $model->active = false;
                $model->save();

                return back()->with('info', 'Element jest używany w historii — został dezaktywowany zamiast usunięcia.');
            }

            return back()->with('error', 'Nie można usunąć: element jest używany w historii operacji.');
        }

        return back()->with('ok', 'Usunięto.');
    }
}
