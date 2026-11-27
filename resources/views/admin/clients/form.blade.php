{{-- Fields shared by the create and edit client forms. --}}
@props(['client'])

<x-form.field name="name" label="Name" :value="$client->name" maxlength="120" required autofocus />
<x-form.field
    name="slug"
    label="Slug"
    :value="$client->slug"
    maxlength="40"
    autocapitalize="none"
    spellcheck="false"
    hint="Used in the client's web addresses, for example /acme. Lowercase letters, numbers and hyphens. Leave it empty to use the name."
/>
