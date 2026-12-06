<dialog x-data="barcodeScanner()"
        x-modal="scanOpen"
        @close="scanOpen = false"
        closedby="any"
        aria-labelledby="scan-modal-title"
        class="shop-dialog no-print">
    <div x-show="scanOpen"
         x-transition:enter="transition ease-out duration-200 transform"
         x-transition:enter-start="opacity-0 scale-95 -translate-y-2"
         x-transition:enter-end="opacity-100 scale-100 translate-y-0"
         class="p-6 flex flex-col gap-3.5">
        <div class="flex items-start justify-between gap-3">
            <h2 id="scan-modal-title" class="hd text-[30px] leading-tight">Scan or enter a code</h2>
            <button type="button" class="sb px-2.5" @click="scanOpen = false" aria-label="Close scanner dialog">&times;</button>
        </div>
        <form action="{{ route('scan.lookup') }}" method="POST" class="flex flex-col gap-3.5">
            @csrf
            <div class="fld">
                <label for="sc-c">Scan or type the code / barcode</label>
                <input class="input-box font-mono" id="sc-c" name="code" type="text" x-model="codeInput" autofocus autocorrect="off" autocapitalize="characters" spellcheck="false" enterkeyhint="search" placeholder="e.g. RS-1001, P-002, or 8901000001028" required>
            </div>

            <div class="flex gap-2.5 justify-end pt-1">
                <button type="button" class="btn btn-q" @click="scanOpen = false">Close</button>
                <button type="submit" class="btn btn-p">Look up</button>
            </div>
        </form>
    </div>
</dialog>
