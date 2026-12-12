<%-- Recursive list of menu items. Override in your theme: templates/Clesson/Silverstripe/Menues/Includes/MenuItems.ss --%>
<ul class="menu__list">
    <% loop $Items %>
    <li class="menu__item menu__item--level-$Level menu__item--$LinkingMode<% if $HasChildren %> menu__item--has-children<% end_if %><% if $ExtraClasses %> $ExtraClasses.ATT<% end_if %>">
        <% if $URL %>
        <a class="menu__link" href="$URL.ATT"<% if $AltTitle %> title="$AltTitle.ATT"<% end_if %><% if $OpenInNew %> target="_blank" rel="noopener noreferrer"<% end_if %><% if $IsCurrent %> aria-current="page"<% end_if %>>
            <% if $Image %><img class="menu__image" src="$Image.URL.ATT" alt="" loading="lazy"><% end_if %>
            <span class="menu__title">$Title</span>
        </a>
        <% else %>
        <span class="menu__label"<% if $AltTitle %> title="$AltTitle.ATT"<% end_if %>>
            <% if $Image %><img class="menu__image" src="$Image.URL.ATT" alt="" loading="lazy"><% end_if %>
            <span class="menu__title">$Title</span>
        </span>
        <% end_if %>
        <% if $HasChildren %>
            <% include Clesson\Silverstripe\Menues\MenuItems Items=$Children %>
        <% end_if %>
    </li>
    <% end_loop %>
</ul>
