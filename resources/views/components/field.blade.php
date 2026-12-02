@props(['name', 'label' => null, 'type' => 'text', 'value' => null, 'options' => [], 'hint' => null, 'required' => false, 'multiple' => false, 'step' => null, 'placeholder' => null, 'attrs' => ''])
@php
    $id = 'f_'.str_replace(['[', ']', '.'], '_', $name);
    $old = old(str_replace(['[', ']'], ['.', ''], $name), $value);
@endphp
<div class="field">
    @if ($type === 'checkbox')
        <input type="hidden" name="{{ $name }}" value="0">
        <label class="check"><input type="checkbox" id="{{ $id }}" name="{{ $name }}" value="1" @checked($old) {!! $attrs !!}> <span>{{ $label }}</span></label>
    @else
        @if ($label)<label for="{{ $id }}">{{ $label }}@if ($required) *@endif</label>@endif
        @if ($type === 'select')
            <select id="{{ $id }}" name="{{ $name }}{{ $multiple ? '[]' : '' }}" @if ($multiple) multiple size="{{ min(8, max(3, count($options))) }}" @endif @required($required) {!! $attrs !!}>
                @unless ($multiple || $required)<option value="">—</option>@endunless
                @foreach ($options as $k => $v)
                    <option value="{{ $k }}" @selected($multiple ? in_array((string) $k, array_map('strval', (array) $old), true) : (string) $old === (string) $k)>{{ $v }}</option>
                @endforeach
            </select>
        @elseif ($type === 'textarea')
            <textarea id="{{ $id }}" name="{{ $name }}" @required($required) placeholder="{{ $placeholder }}" {!! $attrs !!}>{{ $old }}</textarea>
        @else
            <input type="{{ $type }}" id="{{ $id }}" name="{{ $name }}" value="{{ is_array($old) ? '' : $old }}" @required($required) @if ($step) step="{{ $step }}" @endif placeholder="{{ $placeholder }}" {!! $attrs !!}>
        @endif
    @endif
    @if ($hint)<div class="hint">{{ $hint }}</div>@endif
    @error(str_replace(['[', ']'], ['.', ''], $name))<div class="errors">{{ $message }}</div>@enderror
</div>
