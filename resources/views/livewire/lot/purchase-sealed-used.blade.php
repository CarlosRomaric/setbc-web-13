<div class="w-full">
    <x-custom-modal
        formAction="false"
        headerClasses="p-4 sm:px-6 sm:py-4 border-b border-secondary-100 dark:border-secondary-700 uppercase text-center font-semibold"
        contentClasses="relative p-4 sm:px-6 sm:px-5"
        footerClasses="px-4 py-3 sm:flex sm:flex-row-reverse"
    >
    <x-slot name="title">
        <span class="px-3 text-center">
            <h3 class="font-semibold"> liste des Achats liées au code du scellé</h3>
            
           
        </span>
    </x-slot>

    <x-slot name="content">
            <div class="col-md-12">
                 
                <span class="">
                   <h2 class="font-semibold">
                        <?php
                            $purchases = App\Models\Purchase::all();
                            $code = [];
                            foreach ($purchases as $key => $purchase) {
                               $result[] = $purchase[$key];
                            }
                            echo'<pre>';
                                var_dump($result);
                            echo '</pre>';
                          
                        ?>
                   </h2>
                </span>
            </div>
    </x-slot>

    </x-custom-modal>
   
</div>
