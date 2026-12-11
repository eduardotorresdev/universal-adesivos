@if(!$link)
<button type="{{ $type }}" @if($class) :class="{{ $class }}" @endif @if($onClick) @click.prevent="{{ $onClick }}" @endif class="button {{ $className }} button--{{ $style }} {{ $disabled ? 'button--disabled' : '' }}" @if($disabled) disabled="disabled" @endif>
    <div class="button__spinner">
        <x-spinner />
    </div>
    {{ $slot }}
</button>
@else
<a href="{{ $link }}" class="button {{ $className }} button--{{ $style }} {{ $disabled ? 'button--disabled' : '' }}" >
    {{ $slot }}
</a>
@endif