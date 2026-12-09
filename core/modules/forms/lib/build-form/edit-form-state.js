// Plain JS, no shortcode syntax — kept separate from fscript.js (a template
// file) specifically so it stays directly unit-testable via Node's `import()`.
// Receives rendered form configuration explicitly so multiple build-form
// instances on one page cannot overwrite each other's state.
function nb_build_form_edit_state(resource_id, record_id, config = {}) {
  const ai_record_action_fields = config.ai_record_action_fields || [];
  const translation_languages = config.translation_languages || [];
  return {
    resource_id: resource_id,
    record_id: record_id,
    lang: config.initial_lang || "en",
    redirect_on_submit: config.redirect_on_success === true,
    _ai_record_action: config.ai_record_action === true,
    _translation_mode: config.translation_mode || "",
    busy: false,
    submitting: false,
    _edit_form: null,
    ai_busy_field: null,
    ai_busy_all: false,
    translation_empty: {},
    // fields a job of this record is filling, such as a generated cover
    job_fields: [],
    // the form as it was last loaded or saved; leaving the page while it differs asks first
    _saved_state: null,
    _leave_to: null,

    init_edit_state() {
      // Alpine's $el is the element invoking a method (often an action
      // button). Retain the owning form for editor reads and refreshes.
      this._edit_form = this.$el;
      this.form_data = config.record || {};
      this.$store.form_language.current = this.lang;
      this.initialize_translation_empty();
      this.$watch("lang", (lang) => {
        this.set_editors(lang);
      });
      this.$nextTick(() => {
        this.set_editors(this.lang);
        this._saved_state = this.edit_state_json();
      });
      // a link clicked with unsaved changes asks Save, Discard or Keep editing; closing or reloading the tab gets the browser's own question
      document.addEventListener("click", (event) => this.leave_link_click(event), true);
      window.addEventListener("beforeunload", (event) => {
        if (this.has_unsaved_changes()) {
          event.preventDefault();
          event.returnValue = "";
        }
      });
      window.addEventListener("nb:job-start", (event) => this.job_started(event.detail));
      window.addEventListener("nb:job-done", (event) => this.job_done(event.detail));
    },

    edit_state_json() {
      this.sync_editors(this.lang);
      return JSON.stringify({ ...this.form_data, ...this.get_editor_values() });
    },
    has_unsaved_changes() {
      return this._saved_state !== null && !this.submitting && this.edit_state_json() !== this._saved_state;
    },

    leave_link_click(event) {
      if (event.defaultPrevented || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) {
        return;
      }
      const link = event.target.closest?.("a[href]");
      if (!link || (link.target && link.target !== "_self") || link.hasAttribute("download") || link.closest("[contenteditable], dialog")) {
        return;
      }
      const to = new URL(link.href, window.location.href);
      if (!to.protocol.startsWith("http") || to.href.split("#")[0] === window.location.href.split("#")[0]) {
        return;
      }
      if (!this.$refs.nb_leave_dialog || !this.has_unsaved_changes()) {
        return;
      }
      event.preventDefault();
      event.stopPropagation();
      this._leave_to = to.href;
      this.$refs.nb_leave_dialog.showModal();
    },
    leave_choice(choice) {
      const to = this._leave_to;
      this._leave_to = null;
      this.$refs.nb_leave_dialog.close();
      if (!to || choice === "keep") {
        return;
      }
      if (choice === "discard") {
        this._saved_state = null;
        window.location.href = to;
        return;
      }
      Promise.resolve(this.edit_submit(false)).then(() => {
        if (!this.has_unsaved_changes()) {
          window.location.href = to;
        }
      });
    },

    is_job_field(field) {
      return this.job_fields.includes(field);
    },
    job_started(job) {
      if (job.resource === this.resource_id && job.uuid === this.record_id) {
        this.job_fields = [...this.job_fields, ...job.fields];
      }
    },
    // the fields the job filled are read back, the rest of the form stays as it is
    job_done(job) {
      if (job.resource !== this.resource_id || job.uuid !== this.record_id || job.fields.length === 0) {
        return;
      }
      const clear = () => {
        this.job_fields = this.job_fields.filter((field) => !job.fields.includes(field));
      };
      if (job.status !== "done") {
        return clear();
      }
      return nb.api
        .get(nb.base_url + "/api/v1/" + this.resource_id + "/" + this.record_id)
        .then((data) => {
          const record = data[this.resource_id]?.[this.record_id] ?? {};
          job.fields.forEach((field) => {
            if (record[field] !== undefined) {
              this.form_data[field] = record[field];
            }
          });
        })
        .catch(() => {})
        .finally(clear);
    },

    edit_submit(redirect_on_success = this.redirect_on_submit) {
      if (nb.edit?.defer_until_uploaded?.(this._edit_form, () => this.edit_submit(redirect_on_success))) return;
      this.busy = true;
      this.submitting = true;
      this.sync_editors(this.lang);
      const payload = {
        ...this.form_data,
        ...this.get_editor_values(),
      };
      if (payload.keep_password === true) {
        delete payload.password;
      }
      delete payload.keep_password;
      if (config.translation_mode === "field") {
        // lang/translations are bookkeeping added for rendering by
        // get_resource_record_sc() — never persist them back onto the record.
        delete payload.lang;
        delete payload.translations;
      }
      return nb.api
        .put(nb.base_url + "/api/v1/" + this.resource_id + "/" + this.record_id, payload)
        .then((data) => {
          this.busy = false;
          this.submitting = false;
          if (!data.success) {
            nb.notify(data.message);
            return;
          }
          this._saved_state = this.edit_state_json();
          if (!redirect_on_success) {
            nb.notify(nb.text.record_updated);
            return;
          }
          // The record is already updated at this point — data.success is
          // true. This flash message is a nice-to-have for the next page;
          // if it hangs or fails, that must not leave the editor stuck on
          // a page whose Save button never re-enables.
          const go_after_save = () => {
            if (document.referrer && !document.referrer.includes("/nb-admin/")) {
              window.location.href = document.referrer;
            } else {
              window.location.href = config.resource_url || nb.base_url + "/nb-admin/" + this.resource_id;
            }
          };
          return nb.system_message(nb.text.record_updated).then(go_after_save).catch(go_after_save);
        })
        .catch((error) => {
          this.busy = false;
          this.submitting = false;
          nb.notify(error.message || "Could not update record");
        });
    },
    save() {
      return this.edit_submit(false);
    },
    switch_language(lang) {
      if (lang === this.lang) {
        return;
      }
      // the editor content is replaced, which would orphan running uploads
      if (nb.edit?.uploads_pending?.(this._edit_form)) {
        return;
      }
      this.sync_editors(this.lang);
      this.lang = lang;
      this.$store.form_language.current = lang;
    },
    set_editors(lang) {
      if (!this._edit_form) {
        return;
      }
      const editors = this._edit_form.querySelectorAll("[data-nb-edit]");
      editors.forEach((el) => {
        const parts = el.dataset.nbEdit.split(".");
        const field = parts[parts.length - 1];
        const field_data = this.form_data[field];

        if (!field_data || typeof field_data !== "object") {
          return;
        }

        const value = field_data[lang] || "";

        if (el._nb_bubble) {
          nb.bubble_editor.destroy(el);
        }
        if (el._nb_bar) {
          nb.field_bar.detach(el);
        }

        el.innerHTML = this.editor_html_for_display(value);
        nb.edit.init_editor(el, true);
      });
    },
    editor_html_for_display(value) {
      const base_url = nb.base_url === "/" ? "" : nb.base_url.replace(/\/$/, "");
      const normalized = String(value || "").replace(
        /(["', (])\/[\w-]{2,}(\/(?:img\/[0-9a-z]{20,32}\/|download\/[0-9a-z]{20,32}(?=["', )<])))/gi,
        "$1$2",
      );
      if (!base_url) {
        return normalized;
      }
      return normalized.replace(
        /(["', (])\/(img\/[0-9a-z]{20,32}\/|download\/[0-9a-z]{20,32}(?=["', )<]))/gi,
        `$1${base_url}/$2`,
      );
    },
    editor_html_for_storage(value) {
      const base_url = nb.base_url === "/" ? "" : nb.base_url.replace(/\/$/, "");
      const normalized = String(value || "").replace(
        /(["', (])\/[\w-]{2,}(\/(?:img\/[0-9a-z]{20,32}\/|download\/[0-9a-z]{20,32}(?=["', )<])))/gi,
        "$1$2",
      );
      return normalized.replaceAll(`${base_url}/img/`, "/img/")
        .replaceAll(`${base_url}/download/`, "/download/");
    },
    sync_editors(lang) {
      if (!this._edit_form) {
        return;
      }
      const editors = this._edit_form.querySelectorAll("[data-nb-edit]");
      editors.forEach((el) => {
        const parts = el.dataset.nbEdit.split(".");
        const field = parts[parts.length - 1];
        const field_data = this.form_data[field];

        if (!field_data || typeof field_data !== "object") {
          return;
        }

        this.form_data[field][lang] = this.editor_html_for_storage(nb.edit?.editor_html ? nb.edit.editor_html(el) : el.innerHTML.trim());
      });
    },
    get_editor_values() {
      const editor_values = nb.edit.get_field_values(this._edit_form);

      Object.keys(editor_values).forEach((field) => {
        const field_data = this.form_data[field];

        if (field_data && typeof field_data === "object" && typeof editor_values[field] !== "object") {
          delete editor_values[field];
        } else if (typeof editor_values[field] === "string") {
          editor_values[field] = this.editor_html_for_storage(editor_values[field]);
        }
      });

      return editor_values;
    },
    initialize_translation_empty() {
      this.translation_empty = Object.fromEntries(
        ai_record_action_fields.map((field) => [
          field,
          Object.fromEntries(
            translation_languages.map((language) => [
              language,
              this.translation_value_is_empty(this.form_data[field]?.[language]),
            ]),
          ),
        ]),
      );
    },
    translation_value_is_empty(value) {
      const normalized = String(value || "")
        .replace(/<br\s*\/?\s*>/gi, "")
        .replace(/<\/?(?:p|div)[^>]*>/gi, "")
        .replace(/&nbsp;|&#160;/gi, " ");
      return normalized.trim().length === 0;
    },
    translation_field_empty(field, lang) {
      return this.translation_empty[field]?.[lang] === true;
    },
    has_empty_translation_fields(lang) {
      return ai_record_action_fields.some((field) =>
        this.translation_field_empty(field, lang),
      );
    },
    set_translation_empty(field, lang, value) {
      if (!this.translation_empty[field]) {
        this.translation_empty[field] = {};
      }
      this.translation_empty[field][lang] = this.translation_value_is_empty(value);
    },
    sync_ai_input(event, lang) {
      const field = event.target.name;
      if (!field || !ai_record_action_fields.includes(field)) {
        return;
      }
      if (!this.form_data[field] || typeof this.form_data[field] !== "object") {
        this.form_data[field] = {};
      }
      this.form_data[field][lang] = event.target.value;
      this.set_translation_empty(field, lang, this.form_data[field][lang]);
    },
    sync_ai_editor(event, lang) {
      const field = event.target.dataset.nbEdit?.split(".").pop();
      if (!field || !ai_record_action_fields.includes(field)) {
        return;
      }
      this.form_data[field][lang] = event.detail.value;
      this.set_translation_empty(field, lang, event.detail.value);
    },
    ai(field, lang) {
      this.busy = true;
      this.ai_busy_field = field;
      return nb.api
        .post(nb.base_url + "/api/v1/openai/complete", {
          resource: this.resource_id,
          uuid: this.record_id,
          lang: lang,
          field: field,
        })
        .then((data) => {
          this.busy = false;
          this.ai_busy_field = null;
          if (data.success) {
            this.form_data[field][lang] = data.completion;
            this.set_translation_empty(field, lang, data.completion);
            if (data.completion.length === 0) {
              nb.notify("Empty result");
            }
            if (this.lang === lang) {
              this.set_editors(lang);
            }
          } else {
            nb.notify(data.message);
          }
        })
        .catch((err) => {
          this.busy = false;
          this.ai_busy_field = null;
          nb.notify(err.message || "Could not complete AI request");
        });
    },
    ai_all(lang) {
      this.sync_editors(this.lang);
      const values = Object.fromEntries(
        ai_record_action_fields.map((field) => [field, this.form_data[field] || {}]),
      );
      this.busy = true;
      this.ai_busy_all = true;
      return nb.api
        .post(nb.base_url + "/api/v1/openai/complete", {
          resource: this.resource_id,
          uuid: this.record_id,
          lang,
          field: "(all)",
          values,
        })
        .then((data) => {
          this.busy = false;
          this.ai_busy_all = false;
          if (!data.success) {
            nb.notify(data.message);
            return;
          }
          Object.entries(data.completions || {}).forEach(([field, value]) => {
            if (!this.form_data[field] || typeof this.form_data[field] !== "object") {
              this.form_data[field] = {};
            }
            if (this.translation_value_is_empty(this.form_data[field][lang])) {
              this.form_data[field][lang] = value;
              this.set_translation_empty(field, lang, value);
            }
          });
          if (this.lang === lang) {
            this.set_editors(lang);
          }
        })
        .catch((err) => {
          this.busy = false;
          this.ai_busy_all = false;
          nb.notify(err.message || "Could not translate record");
        });
    },
    delete_record() {
      this.busy = true;
      return nb.api
        .delete(nb.base_url + "/api/v1/" + this.resource_id + "/" + this.record_id)
        .then((data) => {
          this.busy = false;
          if (data.success) {
            this._saved_state = null;
            nb.system_message(nb.text.record_deleted);
            window.location.href = config.resource_url || nb.base_url + "/nb-admin/" + this.resource_id;
          } else {
            nb.notify(data.message);
          }
        })
        .catch((error) => {
          this.busy = false;
          nb.notify(error.message || "Could not delete record");
        });
    },
  };
}

// Classic (non-module) script — this file is raw-included inside a plain
// <script> tag by fscript.js, so `function` declarations are already global.
// Set explicitly too so a Node `import()` of this file (as an ES module, for
// tests) can also reach it, since ESM top-level declarations stay private to
// the module otherwise.
globalThis.nb_build_form_edit_state = nb_build_form_edit_state;
