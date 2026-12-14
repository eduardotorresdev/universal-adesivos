<div class="select {{ $className }} form__field">
    @if ($label)
    <label for="{{ $name }}" class="select__label">
        {{ $label }}
    </label>
    @endif
    <div class="select__wrap">
        <select class="select__field" {{ $attributes }} @if($vModel) v-model="{{ $vModel }}" @endif name="{{ $name }}" id="{{ $name }}" @foreach($validators as $validator=> $params)
            @if(is_int($validator))
            data-pristine-{{$params}}
            @else
            data-pristine-{{$validator}}="{{ $params }}"
            @endif
            @endforeach>
            {{ $slot }}
        </select>
    </div>
</div>
