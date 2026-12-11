<div class="modal {{ $show ? 'modal--open' : '' }}">
    <div class="modal__overlay"></div>
    <div class="modal__wrap {{ $className }}">
        <div class="modal__header">
            <button class="modal__close">
                <i class="fa-solid fa-times"></i>
            </button>
        </div>
        <div class="modal__body">
            {{ $slot }}
        </div>
    </div>
</div>
