import Alpine from 'alpinejs';
import { showToast } from '../../components/toast';
import { errorMessage, http, validationErrors } from '../../http';

const URL_BASE = '/api/task-categories';

/** Tab Master Kategori. Tombol mengikuti flag can_* dari backend; backend tetap menegakkan hak aksesnya. */
Alpine.data('taskCategories', () => ({
    categories: [],
    state: 'idle',
    message: '',
    // null: modal tertutup; {} : kategori baru; kategori: ubah.
    editing: null,
    form: { name: '', description: '' },
    errors: {},
    deleting: null,
    busy: false,

    init() {
        this.$watch('section', (section) => {
            if (section === 'categories') this.load();
        });
    },

    async load() {
        if (!this.categories.length) this.state = 'loading';

        try {
            const { data } = await http(URL_BASE);
            this.categories = data;
            this.state = 'ready';
        } catch (error) {
            this.state = 'error';
            this.message = errorMessage(error, 'Gagal memuat master kategori.');
        }
    },

    openForm(category = {}) {
        this.editing = category;
        this.form = { name: category.name ?? '', description: category.description ?? '' };
        this.errors = {};
    },

    async save() {
        const id = this.editing.id;
        await this.run(
            () => http(id ? `${URL_BASE}/${id}` : URL_BASE, { method: id ? 'PATCH' : 'POST', body: this.form }),
            () => (this.editing = null),
            { fieldErrors: true },
        );
    },

    async toggle(category) {
        await this.run(() => http(`${URL_BASE}/${category.id}/status`, { method: 'PATCH', body: { is_active: !category.is_active } }));
    },

    async remove() {
        await this.run(() => http(`${URL_BASE}/${this.deleting.id}`, { method: 'DELETE' }), () => (this.deleting = null));
    },

    async run(request, done = () => {}, { fieldErrors = false } = {}) {
        if (this.busy) return;
        this.busy = true;
        this.errors = {};

        try {
            const { message } = await request();
            done();
            showToast({ title: 'Master Kategori', text: message });
            await this.load();
        } catch (error) {
            const fields = error?.status === 422 ? validationErrors(error) : {};
            if (fieldErrors && error?.status === 422 && (fields.name || fields.description)) {
                this.errors = fields;
            } else {
                if (error?.status === 403 || error?.status === 404 || (error?.status === 422 && !fieldErrors)) {
                    done();
                }
                const firstValidation = Object.values(fields)[0];
                showToast({ type: 'error', title: 'Tindakan gagal', text: firstValidation || errorMessage(error, 'Kategori gagal disimpan.'), duration: 5000 });
                // Hak akses atau data sudah berubah: tampilkan keadaan terbaru.
                await this.load();
            }
        } finally {
            this.busy = false;
        }
    },
}));
