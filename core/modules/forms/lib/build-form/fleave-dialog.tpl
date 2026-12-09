<dialog class="modal" x-ref="nb_leave_dialog">
    <div class="modal-box">
        <h3 class="text-lg font-bold">[#text Unsaved changes#]</h3>
        <p class="py-4">[#text Save your changes before you leave this page?#]</p>
        <div class="modal-action">
            <button type="button" class="btn btn-ghost" @click="leave_choice('keep')">[#text Keep editing#]</button>
            <button type="button" class="btn" @click="leave_choice('discard')">[#text Discard#]</button>
            <button type="button" class="btn btn-primary" @click="leave_choice('save')">[#text Save#]</button>
        </div>
    </div>
    <button type="button" class="modal-backdrop" @click="leave_choice('keep')">[#text Close#]</button>
</dialog>
