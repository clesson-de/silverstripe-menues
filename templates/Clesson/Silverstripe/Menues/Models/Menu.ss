<%-- Default menu template. Override in your theme: templates/Clesson/Silverstripe/Menues/Models/Menu.ss --%>
<% if $Items %>
<nav class="menu menu--$UKey.ATT" aria-label="$Title.ATT">
    <% include Clesson\Silverstripe\Menues\MenuItems Items=$Items %>
</nav>
<% end_if %>
