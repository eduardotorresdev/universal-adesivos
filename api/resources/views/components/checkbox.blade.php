<label class="checkbox">
    <input type="checkbox" name="{{ $name }}" id="{{ $name }}" class="checkbox__input" @if($checked) checked="checked" @endif />
    <span class="checkbox__text">
        {{ $slot }}
    </span>
</label>
