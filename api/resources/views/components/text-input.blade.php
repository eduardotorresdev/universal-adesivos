<div class="input {{ $className }} form__field">
    <label htmlFor="{{ $name }}" class="input__label">{{ $label }}</label>
    <div class="input__wrap">
        <input type="{{ $type }}" @if($maxlength) maxlength="{{ $maxlength }}" @endif class="input__field {{ $classNameInput ?? '' }} {{ $disabled ? 'input__field--disabled' : '' }}" name="{{ $name }}" id="{{ $name }}"
            autoComplete="{{ $autoComplete ? 'on' : 'off' }}"
            placeholder="{{ $placeholder }}"
            @if($vModel) v-model="{{ $vModel }}" @endif
            @if($value) value="{{ $value }}" @endif
            @foreach($validators as $validator => $params)
            @if(is_int($validator))
            data-pristine-{{$params}}
            @else
            data-pristine-{{$validator}}="{{ $params }}"
            @endif
            @endforeach
            />

        <button tabIndex="-1" type="button" class="input__button {{ $type === 'password' ? 'input__button--show' : '' }}">
            <i class="fa-solid fa-eye-slash"></i>
        </button>
    </div>
    <span class="input__helper {{ $helperText ? 'input__helper--show' : '' }}">
        {{ $helperText ?? '' }}
    </span>
    <span class="input__error {{ $errorMessage ? 'input__error--show' : '' }}">
        {{ $errorMessage ?? '' }}
    </span>
</div>
