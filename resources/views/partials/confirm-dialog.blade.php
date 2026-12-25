{{-- One confirm dialog for the whole app.

     A destructive action used to fire on the first click: deleting a category
     or a message, cancelling an order, rejecting a review. The browser's own
     confirm() was never used because it cannot be styled, cannot say what the
     thing is called, and cannot tell "cancel" from "delete" by colour.

     Anything that destroys something carries data-confirm="…" and names the
     item; app.js stops the submit, shows this, and only then lets it through. --}}
<dialog class="tu-confirm" data-confirm-dialog aria-labelledby="confirm-title" aria-describedby="confirm-body">
    <form method="dialog" class="tu-confirm__box">
        <h2 class="tu-confirm__title" id="confirm-title" data-confirm-title>متأكد؟</h2>
        <p class="tu-confirm__body" id="confirm-body" data-confirm-body></p>

        <div class="tu-confirm__actions">
            <button value="cancel" class="btn-ghost" data-confirm-cancel>إلغاء</button>
            <button value="ok" class="btn-danger" data-confirm-ok>أيوه، كمّل</button>
        </div>
    </form>
</dialog>
