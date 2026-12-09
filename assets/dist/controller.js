import { Controller } from '@hotwired/stimulus';
import { connectIconSearch } from './iconstype.js';

export default class extends Controller {
    static values = {
        setsUrl: String,
        searchUrl: String,
        svgUrl: String,
        iconSets: String,
        defaultIconSet: String,
    };

    connect() {
        this.iconSearch = connectIconSearch(this.element, {
            setsUrl: this.setsUrlValue,
            searchUrl: this.searchUrlValue,
            svgUrl: this.svgUrlValue,
            iconSets: this.iconSetsValue,
            defaultIconSet: this.defaultIconSetValue,
        });
    }

    disconnect() {
        this.iconSearch.disconnect();
    }
}
