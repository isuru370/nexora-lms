{{-- The teacher's public page: banner, qualifications, about, links. $member: User --}}
<div class="space-y-6">
    <x-ui.image-upload name="cover" :label="__('Page banner')" shape="banner" :current="$member->coverUrl()"
        :hint="__('At the top of the teacher\'s page. 1600 × 500 is best. JPG or PNG, up to 4 MB.')" />
    <x-ui.input name="qualifications" :label="__('Qualifications')" :value="$member->qualifications" maxlength="200"
        :placeholder="__('e.g. BSc (Hons) Chemistry, University of Colombo · 12 years teaching')" />
    <x-ui.textarea name="about" :label="__('About')" :value="$member->about" :max="1500" rows="6"
        :placeholder="__('How you teach, your results, what students get in your classes…')" />
    <div class="grid gap-5 sm:grid-cols-2">
        <x-ui.input name="youtube_url" type="url" :label="__('YouTube channel')" :value="$member->youtube_url" placeholder="https://youtube.com/@..." :hint="__('Optional')" />
        <x-ui.input name="facebook_url" type="url" :label="__('Facebook page')" :value="$member->facebook_url" placeholder="https://facebook.com/..." :hint="__('Optional')" />
    </div>
</div>
