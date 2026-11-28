@foreach($fields as $field => $definition)
    @php([$label,$type,$options,$required] = array_pad($definition,4,null))
    @php($value = $values[$field] ?? '')
    <label>{{ $label }}
        @if($type==='select')
            <select name="{{ $field }}" @if($required) required @endif>
                @unless($required)<option value="">None</option>@endunless
                @foreach($options as $option => $text)<option value="{{ $option }}" @selected((string)$value===(string)$option)>{{ $text }}</option>@endforeach
            </select>
        @elseif($type==='textarea')
            <textarea name="{{ $field }}" @if($required) required @endif>{{ $value }}</textarea>
        @elseif($type==='file')
            <input type="file" name="{{ $field }}" accept="{{ $options }}">
        @else
            <input name="{{ $field }}" type="{{ $type }}" value="{{ $value }}" @if($type==='number') step="{{ $options ?? 1 }}" @endif @if($required) required @endif>
        @endif
    </label>
@endforeach
