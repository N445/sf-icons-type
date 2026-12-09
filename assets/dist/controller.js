import { Controller } from '@hotwired/stimulus';
import { connectIconSearch } from './iconstype.js';

export default class extends Controller {
    static values = {
        setsUrl: String,
        searchUrl: String,
        browseUrl: String,
        svgUrl: String,
        iconSets: String,
        defaultIconSet: String,
        displayAllIcons: { type: Boolean, default: true },
    };

    connect() {
        this.iconSearch = connectIconSearch(this.element, {
            setsUrl: this.setsUrlValue,
            searchUrl: this.searchUrlValue,
            browseUrl: this.browseUrlValue,
            svgUrl: this.svgUrlValue,
            iconSets: this.iconSetsValue,
            defaultIconSet: this.defaultIconSetValue,
            displayAllIcons: this.displayAllIconsValue,
        });
    }

    disconnect() {
        this.iconSearch.disconnect();
    }
}
