<%-- Breadcrumbs along a menu. Usage: $NavigationMenuBreadcrumbs('main-menu')
     Override in your theme: templates/Clesson/Silverstripe/Menues/Models/Menu_Breadcrumbs.ss --%>
<% if $Breadcrumbs %>
<nav class="breadcrumbs breadcrumbs--$UKey.ATT" aria-label="<%t Clesson\Silverstripe\Menues\Models\Menu.BREADCRUMBS 'Breadcrumb' %>">
    <ol class="breadcrumbs__list">
        <% loop $Breadcrumbs %>
        <li class="breadcrumbs__item<% if $IsCurrent %> breadcrumbs__item--current<% end_if %>">
            <% if $IsCurrent %>
            <span class="breadcrumbs__current" aria-current="page">$Title</span>
            <% else_if $URL %>
            <a class="breadcrumbs__link" href="$URL.ATT"<% if $AltTitle %> title="$AltTitle.ATT"<% end_if %>>$Title</a>
            <% else %>
            <span class="breadcrumbs__label">$Title</span>
            <% end_if %>
        </li>
        <% end_loop %>
    </ol>
</nav>
<% end_if %>
