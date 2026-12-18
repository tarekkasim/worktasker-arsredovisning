<template>
  <footer class="worktasker-footer" aria-label="Information om WorkTasker">
    <strong>WorkTasker Årsredovisning</strong>
    <nav aria-label="Information och villkor">
      <a href="./priser/">Priser</a>
      <RouterLink to="/om">Om tjänsten</RouterLink>
      <a href="./assets/kopvillkor.html">Köpvillkor</a>
      <a href="./assets/integritetspolicy.html">Integritetspolicy</a>
    </nav>
  </footer>
</template>

<style scoped lang="scss">
.worktasker-footer {
  display: flex;
  flex-wrap: wrap;
  justify-content: space-between;
  align-items: center;
  gap: 1rem;
  padding: 1.25rem 1.75rem;
  border-top: 1px solid #dfe6ef;
  background: #f7f9fc;
  color: #184993;
  font-size: .9rem;
  nav { display: flex; flex-wrap: wrap; gap: 1.5rem; }
  a { color: #184993; text-decoration: underline; text-underline-offset: .2em; }
}
</style>
