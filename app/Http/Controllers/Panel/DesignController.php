<?php

namespace App\Http\Controllers\Panel;

use App\Models\DesignFont;
use App\Models\Voucher;
use App\Models\VoucherDesign;
use App\Models\VoucherTemplate;
use App\Services\Audit;
use App\Services\Vouchers\VoucherRenderer;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/** Library of voucher graphic designs with a visual editor and live preview. */
class DesignController extends PanelController
{
    public function index()
    {
        $this->requireAdmin();

        return view('panel.designs.index', ['designs' => VoucherDesign::forCompany($this->company())->orderBy('name')->get(),
            'fonts' => DesignFont::forCompany($this->company())->get()]);
    }

    public function edit(?int $id = null)
    {
        $this->requireAdmin();
        $design = $id ? VoucherDesign::forCompany($this->company())->findOrFail($id)
            : new VoucherDesign(['name' => 'Nowy wzór', 'config' => VoucherDesign::defaultConfig(), 'active' => true, 'category' => 'classic']);

        return view('panel.designs.edit', [
            'design' => $design,
            'cfg' => $design->mergedConfig(),
            'fonts' => VoucherRenderer::availableFonts($this->company()),
            'templates' => VoucherTemplate::forCompany($this->company())->pluck('name', 'id')->all(),
            'preview' => app(VoucherRenderer::class)->html($this->company(), $design, null),
        ]);
    }

    public function save(Request $request, ?int $id = null)
    {
        $this->requireAdmin();
        $design = $id ? VoucherDesign::forCompany($this->company())->findOrFail($id) : new VoucherDesign(['company_id' => $this->company()->id]);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'], 'category' => ['required', 'string', 'max:30'],
            'active' => ['nullable', 'boolean'], 'is_default' => ['nullable', 'boolean'],
            'season_from' => ['nullable', 'regex:/^\d{2}-\d{2}$/'], 'season_to' => ['nullable', 'regex:/^\d{2}-\d{2}$/'],
            'template_ids' => ['nullable', 'array'], 'template_ids.*' => ['integer'],
            'background' => ['nullable', 'image', 'max:4096'], 'logo' => ['nullable', 'image', 'max:2048'],
            'remove_background' => ['nullable', 'boolean'],
        ]);
        $design->fill([
            'name' => $data['name'], 'category' => $data['category'], 'active' => (bool) ($data['active'] ?? false),
            'is_default' => (bool) ($data['is_default'] ?? false), 'season_from' => $data['season_from'] ?? null, 'season_to' => $data['season_to'] ?? null,
            'template_ids' => ! empty($data['template_ids']) ? array_map('intval', $data['template_ids']) : null,
            'config' => $this->configFromRequest($request),
        ]);
        if ($request->hasFile('background')) {
            $design->background_path = $request->file('background')->store('designs/'.$this->company()->id, 'public');
        } elseif (! empty($data['remove_background'])) {
            $design->background_path = null;
        }
        if ($request->hasFile('logo')) {
            $design->logo_path = $request->file('logo')->store('designs/'.$this->company()->id, 'public');
        }
        $design->save();
        if ($design->is_default) {
            VoucherDesign::forCompany($this->company())->whereKeyNot($design->id)->update(['is_default' => false]);
        }
        Audit::log($this->ctx($request), 'design.saved', $design);

        return redirect('/wzory/'.$design->id)->with('ok', 'Wzór zapisany.');
    }

    /** Live preview (HTML fragment) of unsaved editor state. */
    public function preview(Request $request, VoucherRenderer $renderer)
    {
        $this->requireAdmin();
        $design = new VoucherDesign(['company_id' => $this->company()->id, 'config' => $this->configFromRequest($request)]);
        if ($id = (int) $request->input('id')) {
            $saved = VoucherDesign::forCompany($this->company())->find($id);
            $design->background_path = $saved?->background_path;
            $design->logo_path = $saved?->logo_path;
        }

        return response($renderer->html($this->company(), $design, null, [
            'amount' => $request->input('sample_amount', '200,00 zł'),
            'dedication' => $request->input('sample_dedication', 'Wszystkiego najlepszego!'),
            'recipient' => $request->input('sample_recipient', 'Dla: Anny'),
        ]));
    }

    public function previewPdf(int $id, VoucherRenderer $renderer)
    {
        $design = VoucherDesign::forCompany($this->company())->findOrFail($id);

        return response($renderer->previewPdf($this->company(), $design), 200, ['Content-Type' => 'application/pdf']);
    }

    public function uploadFont(Request $request)
    {
        $this->requireAdmin();
        $data = $request->validate(['family' => ['required', 'string', 'max:60', 'regex:/^[\pL0-9 \-]+$/u'], 'font' => ['required', 'file', 'max:4096']]);
        $ext = strtolower($request->file('font')->getClientOriginalExtension());
        abort_unless(in_array($ext, ['ttf', 'otf', 'woff2'], true), 422, 'Dozwolone formaty: .ttf, .otf, .woff2');
        $path = $request->file('font')->storeAs('fonts/'.$this->company()->id, Str::random(20).'.'.$ext, 'local');
        DesignFont::create(['company_id' => $this->company()->id, 'family' => $data['family'], 'path' => $path, 'format' => $ext]);

        return back()->with('ok', 'Czcionka dodana. Sprawdź podgląd polskich znaków: ąćęłńóśźż ĄĆĘŁŃÓŚŹŻ.');
    }

    public function destroy(Request $request, int $id)
    {
        $this->requireAdmin();
        $design = VoucherDesign::forCompany($this->company())->findOrFail($id);
        if (Voucher::where('voucher_design_id', $design->id)->exists()) {
            $design->update(['active' => false]);

            return redirect('/wzory')->with('info', 'Wzór jest użyty w voucherach — został dezaktywowany.');
        }
        $design->delete();

        return redirect('/wzory')->with('ok', 'Usunięto wzór.');
    }

    private function configFromRequest(Request $request): array
    {
        $cfg = VoucherDesign::defaultConfig();
        $hex = fn ($v, $d) => is_string($v) && preg_match('/^#[0-9A-Fa-f]{6}$/', $v) ? $v : $d;
        $fonts = VoucherRenderer::availableFonts($this->company());
        $font = fn ($v, $d) => in_array($v, $fonts, true) ? $v : $d;
        $cfg['width_mm'] = max(80, min(297, (int) $request->input('width_mm', $cfg['width_mm'])));
        $cfg['height_mm'] = max(50, min(210, (int) $request->input('height_mm', $cfg['height_mm'])));
        $cfg['background_color'] = $hex($request->input('background_color'), $cfg['background_color']);
        $cfg['accent_color'] = $hex($request->input('accent_color'), $cfg['accent_color']);
        $cfg['text_color'] = $hex($request->input('text_color'), $cfg['text_color']);
        foreach (['heading', 'body', 'dedication'] as $k) {
            $cfg['fonts'][$k] = $font($request->input('font_'.$k), $cfg['fonts'][$k]);
        }
        $cfg['title'] = mb_substr((string) $request->input('title', $cfg['title']), 0, 80);
        $cfg['footer'] = mb_substr((string) $request->input('footer', $cfg['footer']), 0, 300);
        foreach (VoucherDesign::ELEMENTS as $el) {
            $in = (array) $request->input('el.'.$el, []);
            if ($in === []) {
                continue;
            }
            $cfg['elements'][$el] = array_merge($cfg['elements'][$el], [
                'x' => max(0, min(290, (float) ($in['x'] ?? $cfg['elements'][$el]['x']))),
                'y' => max(0, min(205, (float) ($in['y'] ?? $cfg['elements'][$el]['y']))),
                'size' => max(4, min(80, (float) ($in['size'] ?? $cfg['elements'][$el]['size']))),
                'visible' => (bool) ($in['visible'] ?? false),
            ]);
            if (isset($in['weight'])) {
                $cfg['elements'][$el]['weight'] = $in['weight'] === 'bold' ? 'bold' : 'normal';
            }
            if (isset($in['align'])) {
                $cfg['elements'][$el]['align'] = in_array($in['align'], ['left', 'center', 'right'], true) ? $in['align'] : 'left';
            }
            if (! empty($in['color'])) {
                $cfg['elements'][$el]['color'] = $hex($in['color'], null);
            }
        }

        return $cfg;
    }
}
