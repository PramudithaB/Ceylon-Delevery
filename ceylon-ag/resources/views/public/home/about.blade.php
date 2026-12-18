<section class="public-section" id="about" aria-labelledby="about-title">
    <div class="container">
        <div class="row g-5 align-items-center">
            <div class="col-lg-5 order-lg-2">
                <div class="about-panel">
                    <x-public.logo :size="64" class="mb-4" />
                    <ul class="list-unstyled about-list mb-0">
                        <li><i class="bi bi-upc"></i><span><strong>One Waybill ID per parcel</strong>Printed on its label with a barcode</span></li>
                        <li><i class="bi bi-arrow-left-right"></i><span><strong>Scanned at every step</strong>Warehouse, shipping and delivery</span></li>
                        <li><i class="bi bi-clock-history"></i><span><strong>Status history kept</strong>Each step saved with its date and time</span></li>
                    </ul>
                </div>
            </div>
            <div class="col-lg-7 order-lg-1">
                <x-public.section-heading eyebrow="About Us" title="About Ceylon AG" :center="false" id="about-title">
                    Ceylon AG is a parcel delivery service. We register every order, label and process each parcel at our warehouse, and send it out for delivery, recording every step along the way.
                </x-public.section-heading>
                <p class="text-secondary mb-4">That record is what you see when you track your parcel: where it is now, and when each step happened.</p>
                <a href="#track" class="btn btn-ceylon rounded-pill px-4"><i class="bi bi-search me-2"></i>Track Your Parcel</a>
            </div>
        </div>
    </div>
</section>
